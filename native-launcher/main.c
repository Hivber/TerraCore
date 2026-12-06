#define _GNU_SOURCE
#include <sys/types.h>
#include <sys/stat.h>
#include <sys/wait.h>
#include <fcntl.h>
#include <unistd.h>
#include <limits.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <errno.h>

#define TRAILER "TCRPAY01"
#define TRAILER_LEN 8
static const char *allowed[] = {
 "PocketMine-MP.phar","php.ini","server.properties","genisys.yml",
 "pocketmine.yml","experimental.yml","bin/php",NULL
};
static void die(const char *s){ fprintf(stderr,"[TerraCore] %s\n",s); exit(1); }
static unsigned long long octal(const char *p,size_t n){
 unsigned long long v=0; size_t i=0; while(i<n && (p[i]==' '||p[i]=='\0'))i++;
 for(;i<n && p[i]>='0'&&p[i]<='7';i++) v=(v<<3)+(unsigned)(p[i]-'0');
 return v;
}
static int permitted(const char *p){ for(int i=0;allowed[i];i++) if(!strcmp(p,allowed[i]))return 1; return 0; }
static void parent_dirs(const char *path){
 char b[PATH_MAX]; if(strlen(path)>=sizeof(b))die("安装路径过长");
 strcpy(b,path); for(char *p=b+1;*p;p++) if(*p=='/'){*p=0;mkdir(b,0700);*p='/';}
}
static void extract_payload(int self,int rootfd,off_t start,off_t end){
 unsigned char h[512];
 while(start+512<=end){
  if(pread(self,h,512,start)!=512)die("读取内置安装包失败");
  int zero=1; for(int i=0;i<512;i++)if(h[i]){zero=0;break;} if(zero)break;
  char name[101]; memcpy(name,h,100); name[100]=0;
  unsigned long long size=octal((char*)h+124,12);
  if(size>(unsigned long long)(end-start-512))die("安装包条目长度无效");
  if(permitted(name)){
   struct stat st;
   if(fstatat(rootfd,name,&st,0)!=0 && errno==ENOENT){
    parent_dirs(name);
    int out=openat(rootfd,name,O_WRONLY|O_CREAT|O_EXCL,0700);
    if(out<0)die("无法创建安装文件");
    char buf[65536]; off_t pos=start+512; unsigned long long left=size;
    while(left){ size_t n=left>sizeof(buf)?sizeof(buf):(size_t)left;
     if(pread(self,buf,n,pos)!=(ssize_t)n || write(out,buf,n)!=(ssize_t)n)die("写入安装文件失败");
     pos+=n; left-=n;
    }
    fsync(out); close(out);
    if(!strcmp(name,"bin/php"))fchmodat(rootfd,name,0700,0);
    else fchmodat(rootfd,name,0600,0);
    printf("[安装] %s\n",name);
   }
  }
  start+=512+((size+511)/512)*512;
 }
}
static int php_check(const char *php){
 const char *code="if(PHP_VERSION !== '7.2.8' || !PHP_ZTS || PHP_SAPI !== 'cli') exit(11); foreach(['pthreads','sockets','curl','yaml','sqlite3','zlib'] as $e){if(!extension_loaded($e))exit(12);} if(!class_exists('Thread',false) || version_compare(phpversion('pthreads')?:'0','3.1.5','<'))exit(13);";
 pid_t p=fork(); if(p<0)return 1;
 if(p==0){execl(php,php,"-c","php.ini","-r",code,(char*)NULL);_exit(127);}
 int st=0; if(waitpid(p,&st,0)<0)return 1; return !WIFEXITED(st)||WEXITSTATUS(st)!=0;
}
int main(int argc,char **argv){
 struct utsname_dummy {char x;} dummy; (void)dummy;
 if(!getenv("PREFIX") || !getenv("PREFIX")[0])die("仅支持 Android Termux 环境，请在 Termux 中运行");
 char exe[PATH_MAX]; ssize_t n=readlink("/proc/self/exe",exe,sizeof(exe)-1); if(n<=0)die("无法定位当前程序"); exe[n]=0;
 char *slash=strrchr(exe,'/'); if(!slash)die("无法定位安装目录"); *slash=0;
 if(chdir(exe)!=0)die("无法进入程序目录");
 int self=open("/proc/self/exe",O_RDONLY); if(self<0)die("无法读取程序内置数据");
 off_t total=lseek(self,0,SEEK_END); unsigned char tail[16];
 if(total<16 || pread(self,tail,16,total-16)!=16 || memcmp(tail+8,TRAILER,8))die("程序内未找到有效的 TerraCore 安装数据");
 unsigned long long len=0; for(int i=0;i<8;i++)len=(len<<8)|tail[i];
 if(len>(unsigned long long)(total-16))die("内置安装数据长度无效");
 off_t start=total-16-(off_t)len;
 int rootfd=open(".",O_RDONLY|O_DIRECTORY); if(rootfd<0)die("无法打开安装目录");
 extract_payload(self,rootfd,start,total-16); close(rootfd); close(self);
 if(access("PocketMine-MP.phar",R_OK)!=0 || access("bin/php",X_OK)!=0 || access("php.ini",R_OK)!=0)die("核心文件或 PHP 运行环境缺失，安装未完成");
 printf("[检查] PHP 7.2.8 ZTS 与必需扩展...\n");
 if(php_check("./bin/php"))die("PHP 环境检查失败；请检查 Termux 运行库及 bin/php");
 printf("[检查] PHAR 与配置文件存在\n");
 if(argc>1 && !strcmp(argv[1],"--check-only")){puts("[完成] 环境检查通过，未启动服务端");return 0;}
 puts("[启动] 正在启动 TerraCore...");
 char **args=calloc((size_t)argc+5,sizeof(char*)); if(!args)die("内存不足");
 args[0]="./bin/php"; args[1]="-c"; args[2]="php.ini"; args[3]="PocketMine-MP.phar";
 for(int i=1;i<argc;i++)args[i+3]=argv[i];
 execv(args[0],args); perror("启动 PHP 失败"); return 1;
}
