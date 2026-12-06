#define _GNU_SOURCE
#include <sys/types.h>
#include <sys/stat.h>
#include <sys/wait.h>
#include <sys/file.h>
#include <sys/utsname.h>
#include <fcntl.h>
#include <unistd.h>
#include <limits.h>
#include <stdint.h>
#include <openssl/evp.h>
#include <openssl/crypto.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <errno.h>
#include <signal.h>
#include <time.h>

#define TRAILER "TCRPAY01"
#define BLOCK_SIZE 512
static const char *allowed[] = {
    "PocketMine-MP.phar.enc", "php.ini", "server.properties", "genisys.yml",
    "pocketmine.yml", "experimental.yml", "THIRD-PARTY-NOTICES.txt",
    "LICENSE-LGPL-3.0-or-later.txt", "LICENSE-PHP-3.01.txt",
    "LICENSE-Apache-2.0-OpenSSL.txt", "LICENSE-BSD-3-Clause-PHP-Parser.txt",
    "LICENSE-MIT-Composer-Semver.txt", "bin/php", NULL
};

static volatile sig_atomic_t active_child = -1;
static volatile sig_atomic_t received_signal = 0;
static char temporary_core_path[PATH_MAX];

static void cleanup_temporary_core(void) {
    if (temporary_core_path[0] != '\0') {
        unlink(temporary_core_path);
        temporary_core_path[0] = '\0';
    }
}

static void forward_signal(int signal_number) {
    received_signal = signal_number;
    pid_t child = (pid_t)active_child;
    if (child > 0) {
        kill(child, signal_number);
    }
}

static void die(const char *message) {
    fprintf(stderr, "\n[TerraCore] ERROR: %s\n", message);
    exit(1);
}

static unsigned long long parse_octal(const char *value, size_t length) {
    unsigned long long result = 0;
    size_t i = 0;
    while (i < length && (value[i] == ' ' || value[i] == '\0')) i++;
    for (; i < length && value[i] >= '0' && value[i] <= '7'; i++) {
        result = (result << 3) + (unsigned)(value[i] - '0');
    }
    return result;
}

static int allowed_file(const char *name) {
    for (int i = 0; allowed[i] != NULL; i++) {
        if (strcmp(name, allowed[i]) == 0) return 1;
    }
    return 0;
}

static int write_all(int fd, const void *buffer, size_t length) {
    const unsigned char *p = (const unsigned char *)buffer;
    while (length > 0) {
        ssize_t written = write(fd, p, length);
        if (written < 0) {
            if (errno == EINTR) continue;
            return -1;
        }
        if (written == 0) return -1;
        p += written;
        length -= (size_t)written;
    }
    return 0;
}

static int read_at_all(int fd, void *buffer, size_t length, off_t offset) {
    unsigned char *p = (unsigned char *)buffer;
    while (length > 0) {
        ssize_t received = pread(fd, p, length, offset);
        if (received < 0) {
            if (errno == EINTR) continue;
            return -1;
        }
        if (received == 0) return -1;
        p += received;
        offset += received;
        length -= (size_t)received;
    }
    return 0;
}

static int is_zero_block(const unsigned char *block) {
    for (size_t i = 0; i < BLOCK_SIZE; i++) {
        if (block[i] != 0) return 0;
    }
    return 1;
}

static void validate_tar_header(const unsigned char *header) {
    unsigned long long expected = parse_octal((const char *)header + 148, 8);
    unsigned long long actual = 0;
    for (size_t i = 0; i < BLOCK_SIZE; i++) {
        actual += (i >= 148 && i < 156) ? 32U : header[i];
    }
    if (expected == 0 || expected != actual) die("内置安装包头校验失败");
    if (header[156] != 0 && header[156] != '0') die("内置安装包包含不支持的文件类型");
}

static int open_bin_dir(int rootfd) {
    int fd = openat(rootfd, "bin", O_RDONLY | O_DIRECTORY | O_NOFOLLOW);
    if (fd >= 0) return fd;
    if (errno != ENOENT) die("bin 目录不是安全的普通目录");
    if (mkdirat(rootfd, "bin", 0700) != 0 && errno != EEXIST) die("无法创建 bin 目录");
    fd = openat(rootfd, "bin", O_RDONLY | O_DIRECTORY | O_NOFOLLOW);
    if (fd < 0) die("无法打开 bin 目录");
    return fd;
}

static void extract_one(int self, int rootfd, const char *name,
                        off_t data_offset, unsigned long long size) {
    int is_php = strcmp(name, "bin/php") == 0;
    int is_core = strcmp(name, "PocketMine-MP.phar") == 0;
    if (is_core) return;
    int dirfd = is_php ? open_bin_dir(rootfd) : rootfd;
    const char *leaf = is_php ? "php" : name;
    struct stat existing;

    if (fstatat(dirfd, leaf, &existing, AT_SYMLINK_NOFOLLOW) == 0) {
        if (!S_ISREG(existing.st_mode) || existing.st_uid != geteuid()) {
            die("安装目标不是当前用户拥有的普通文件，拒绝使用或覆盖");
        }
        if (!is_core) {
            if (is_php && (existing.st_mode & 0111) == 0) {
                if (fchmodat(dirfd, leaf, 0700, 0) != 0) die("无法设置 PHP 执行权限");
            }
            if (is_php) close(dirfd);
            return;
        }
    } else if (errno != ENOENT) {
        die("无法检查安装目标文件");
    }

    char temporary[96];
    snprintf(temporary, sizeof(temporary), ".terracore-%s-%ld.tmp",
             is_core ? "core" : "php", (long)getpid());
    int output = openat(dirfd, temporary, O_WRONLY | O_CREAT | O_EXCL | O_NOFOLLOW, 0600);
    if (output < 0) {
        if (errno == EEXIST) {
            unlinkat(dirfd, temporary, 0);
            output = openat(dirfd, temporary, O_WRONLY | O_CREAT | O_EXCL | O_NOFOLLOW, 0600);
        }
        if (output < 0) die("无法创建临时安装文件");
    }

    unsigned char buffer[65536];
    off_t offset = data_offset;
    unsigned long long remaining = size;
    while (remaining > 0) {
        size_t amount = remaining > sizeof(buffer) ? sizeof(buffer) : (size_t)remaining;
        if (read_at_all(self, buffer, amount, offset) != 0 ||
            write_all(output, buffer, amount) != 0) {
            close(output);
            unlinkat(dirfd, temporary, 0);
            die("写入安装文件失败");
        }
        offset += (off_t)amount;
        remaining -= amount;
    }
    if (fsync(output) != 0 || fchmod(output, is_php ? 0700 : 0600) != 0) {
        close(output);
        unlinkat(dirfd, temporary, 0);
        die("安装文件同步或权限设置失败");
    }
    if (close(output) != 0 || renameat(dirfd, temporary, dirfd, leaf) != 0) {
        unlinkat(dirfd, temporary, 0);
        die("无法原子安装文件");
    }
    fsync(dirfd);
    printf("[安装] %s%s\n", name, is_core ? "（核心已更新）" : "");
    if (is_php) close(dirfd);
}

static int decrypt_core_payload_to_fd(int self, off_t data_offset,
                                            unsigned long long size, int output) {
    if (size < 28) return -1; /* 12-byte nonce + 16-byte GCM tag */
    unsigned char metadata[28];
    unsigned char key[32];
    unsigned char input[65536];
    unsigned char plaintext[65536 + EVP_MAX_BLOCK_LENGTH];
    EVP_CIPHER_CTX *ctx = NULL;
    int result = -1;

    for (size_t i = 0; i < sizeof(key); i++) {
        key[i] = TERRACORE_CORE_KEY_MASKED[i] ^ TERRACORE_CORE_KEY_MASK[i];
    }
    if (read_at_all(self, metadata, sizeof(metadata), data_offset) != 0) goto cleanup;
    ctx = EVP_CIPHER_CTX_new();
    if (ctx == NULL) goto cleanup;
    if (EVP_DecryptInit_ex(ctx, EVP_aes_256_gcm(), NULL, NULL, NULL) != 1) goto cleanup;
    if (EVP_CIPHER_CTX_ctrl(ctx, EVP_CTRL_GCM_SET_IVLEN, 12, NULL) != 1) goto cleanup;
    if (EVP_DecryptInit_ex(ctx, NULL, NULL, key, metadata) != 1) goto cleanup;

    off_t offset = data_offset + 28;
    unsigned long long remaining = size - 28;
    while (remaining > 0) {
        size_t amount = remaining > sizeof(input) ? sizeof(input) : (size_t)remaining;
        int produced = 0;
        if (read_at_all(self, input, amount, offset) != 0) goto cleanup;
        if (EVP_DecryptUpdate(ctx, plaintext, &produced, input, (int)amount) != 1) goto cleanup;
        if (produced > 0 && write_all(output, plaintext, (size_t)produced) != 0) goto cleanup;
        offset += (off_t)amount;
        remaining -= amount;
    }

    if (EVP_CIPHER_CTX_ctrl(ctx, EVP_CTRL_GCM_SET_TAG, 16, metadata + 12) != 1) goto cleanup;
    int final_length = 0;
    if (EVP_DecryptFinal_ex(ctx, plaintext, &final_length) != 1) goto cleanup;
    if (final_length > 0 && write_all(output, plaintext, (size_t)final_length) != 0) goto cleanup;
    result = 0;

cleanup:
    if (ctx != NULL) EVP_CIPHER_CTX_free(ctx);
    OPENSSL_cleanse(key, sizeof(key));
    OPENSSL_cleanse(input, sizeof(input));
    OPENSSL_cleanse(plaintext, sizeof(plaintext));
    OPENSSL_cleanse(metadata, sizeof(metadata));
    return result;
}

static void extract_core_to_private_temp(int self, off_t data_offset,
                                         unsigned long long size) {
    const char *tmpdir = getenv("TMPDIR");
    if (tmpdir == NULL || tmpdir[0] != '/' || strlen(tmpdir) > PATH_MAX - 64) {
        die("未检测到安全的 Termux 临时目录");
    }
    struct stat tmp_info;
    if (stat(tmpdir, &tmp_info) != 0 || !S_ISDIR(tmp_info.st_mode) ||
        tmp_info.st_uid != geteuid() || (tmp_info.st_mode & 0077) != 0) {
        die("临时目录权限不安全，拒绝写入核心文件");
    }
    int n = snprintf(temporary_core_path, sizeof(temporary_core_path),
                     "%s/terracore-core-XXXXXX.phar", tmpdir);
    if (n < 0 || (size_t)n >= sizeof(temporary_core_path)) {
        die("临时核心路径过长");
    }
    int output = mkstemps(temporary_core_path, 5);
    if (output < 0) die("无法创建私有临时核心文件");
    if (fchmod(output, 0600) != 0) {
        close(output);
        cleanup_temporary_core();
        die("无法保护临时核心文件权限");
    }
    if (decrypt_core_payload_to_fd(self, data_offset, size, output) != 0) {
        close(output);
        cleanup_temporary_core();
        die("核心载荷 AES-256-GCM 认证失败；文件损坏或密钥不匹配，拒绝启动");
    }
    if (fsync(output) != 0 || close(output) != 0) {
        cleanup_temporary_core();
        die("同步私有临时核心文件失败");
    }
    if (atexit(cleanup_temporary_core) != 0) {
        cleanup_temporary_core();
        die("无法注册临时核心清理处理器");
    }
}

static void extract_payload(int self, int rootfd, off_t start, off_t end) {
    unsigned char header[BLOCK_SIZE];
    int seen_core = 0, seen_php = 0, seen_ini = 0;
    while (start + BLOCK_SIZE <= end) {
        if (read_at_all(self, header, sizeof(header), start) != 0) die("读取内置安装包失败");
        if (is_zero_block(header)) break;
        validate_tar_header(header);

        char name[101];
        memcpy(name, header, 100);
        name[100] = '\0';
        size_t name_length = strnlen(name, 100);
        if (name_length == 100) die("内置文件名过长");
        unsigned long long size = parse_octal((const char *)header + 124, 12);
        if (size > (unsigned long long)(end - start - BLOCK_SIZE)) die("内置文件长度无效");

        if (allowed_file(name)) {
            if (strcmp(name, "PocketMine-MP.phar.enc") == 0) seen_core = 1;
            if (strcmp(name, "bin/php") == 0) seen_php = 1;
            if (strcmp(name, "php.ini") == 0) seen_ini = 1;
            if (strcmp(name, "PocketMine-MP.phar.enc") == 0) {
                extract_core_to_private_temp(self, start + BLOCK_SIZE, size);
            } else {
                extract_one(self, rootfd, name, start + BLOCK_SIZE, size);
            }
        }
        unsigned long long padded = (size + BLOCK_SIZE - 1) / BLOCK_SIZE * BLOCK_SIZE;
        if (padded > (unsigned long long)(end - start - BLOCK_SIZE)) die("内置文件块越界");
        start += BLOCK_SIZE + (off_t)padded;
    }
    if (!seen_core || !seen_php || !seen_ini) die("内置安装包缺少核心文件、PHP 或 php.ini");
}

static int run_php_check(const char *php, const char *code) {
    pid_t child = fork();
    if (child < 0) return 1;
    if (child == 0) {
        execl(php, php, "-c", "php.ini", "-r", code, (char *)NULL);
        _exit(127);
    }
    int status = 0;
    if (waitpid(child, &status, 0) < 0) return 1;
    return !WIFEXITED(status) || WEXITSTATUS(status) != 0;
}

static int validate_runtime(const char *php) {
    const char *code =
        "if(PHP_VERSION !== '7.2.8' || !PHP_ZTS || PHP_SAPI !== 'cli') exit(11);"
        "foreach(['pthreads','sockets','curl','yaml','sqlite3','zlib'] as $e){"
        "if(!extension_loaded($e)) exit(12);}"
        "if(!class_exists('Thread',false) || "
        "version_compare(phpversion('pthreads')?:'0','3.1.5','<')) exit(13);";
    return run_php_check(php, code);
}

static int validate_phar(const char *php, const char *core_path) {
    char encoded_path[((PATH_MAX + 2) / 3) * 4 + 1];
    static const char alphabet[] = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";
    size_t input_length = strlen(core_path), out = 0;
    for (size_t i = 0; i < input_length; i += 3) {
        unsigned int a = (unsigned char)core_path[i];
        unsigned int b = i + 1 < input_length ? (unsigned char)core_path[i + 1] : 0;
        unsigned int d = i + 2 < input_length ? (unsigned char)core_path[i + 2] : 0;
        encoded_path[out++] = alphabet[a >> 2];
        encoded_path[out++] = alphabet[((a & 3) << 4) | (b >> 4)];
        encoded_path[out++] = i + 1 < input_length ? alphabet[((b & 15) << 2) | (d >> 6)] : '=';
        encoded_path[out++] = i + 2 < input_length ? alphabet[d & 63] : '=';
    }
    encoded_path[out] = '\0';
    char code[PATH_MAX * 2 + 512];
    snprintf(code, sizeof(code),
        "$p=new Phar(base64_decode('%s'));"
        "if(!$p->offsetExists('src/pocketmine/PocketMine.php') || "
        "!$p->offsetExists('src/pocketmine/Server.php')) exit(21);"
        "$s=$p->getSignature(); if(!is_array($s) || "
        "strtoupper(isset($s['hash_type'])?$s['hash_type']:'')!=='SHA-256') exit(22);",
        encoded_path);
    return run_php_check(php, code);
}

static int read_management(const char *php, int *enabled, int *max_restarts, int *delay) {
    int pipefd[2];
    if (pipe(pipefd) != 0) return -1;
    pid_t child = fork();
    if (child < 0) { close(pipefd[0]); close(pipefd[1]); return -1; }
    if (child == 0) {
        close(pipefd[0]);
        dup2(pipefd[1], STDOUT_FILENO);
        close(pipefd[1]);
        const char *code =
            "$c=@yaml_parse_file('genisys.yml');"
            "$m=is_array($c)&&isset($c['management'])?$c['management']:[];"
            "echo !empty($m['auto-restart'])?'1':'0',\"\\n\";"
            "echo isset($m['max-restarts'])?(int)$m['max-restarts']:5,\"\\n\";"
            "echo isset($m['restart-delay'])?(int)$m['restart-delay']:5,\"\\n\";";
        execl(php, php, "-c", "php.ini", "-r", code, (char *)NULL);
        _exit(127);
    }
    close(pipefd[1]);
    char output[128];
    ssize_t count = read(pipefd[0], output, sizeof(output) - 1);
    close(pipefd[0]);
    int status = 0;
    if (waitpid(child, &status, 0) < 0 || !WIFEXITED(status) || WEXITSTATUS(status) != 0 || count <= 0) return -1;
    output[count] = '\0';
    int a = 0, m = 5, d = 5;
    if (sscanf(output, "%d%d%d", &a, &m, &d) != 3) return -1;
    *enabled = a != 0;
    *max_restarts = m < 1 ? 1 : (m > 100 ? 100 : m);
    *delay = d < 0 ? 0 : (d > 300 ? 300 : d);
    return 0;
}

static int run_server(const char *php, const char *core_path, int argc, char **argv) {
    struct sigaction action;
    memset(&action, 0, sizeof(action));
    action.sa_handler = forward_signal;
    sigemptyset(&action.sa_mask);
    if (sigaction(SIGINT, &action, NULL) != 0 ||
        sigaction(SIGTERM, &action, NULL) != 0) {
        die("无法安装安全的终止信号处理器");
    }

    int restart_count = 0;
    for (;;) {
        pid_t child = fork();
        if (child < 0) die("无法创建服务端进程");
        if (child == 0) {
            signal(SIGINT, SIG_DFL);
            signal(SIGTERM, SIG_DFL);
            char **args = calloc((size_t)argc + 5, sizeof(char *));
            if (!args) _exit(127);
            args[0] = (char *)php;
            args[1] = "-c";
            args[2] = "php.ini";
            args[3] = (char *)core_path;
            for (int i = 1; i < argc; i++) args[i + 3] = argv[i];
            execv(php, args);
            _exit(127);
        }

        active_child = (sig_atomic_t)child;
        int status = 0;
        pid_t waited;
        do {
            waited = waitpid(child, &status, 0);
        } while (waited < 0 && errno == EINTR);
        active_child = -1;
        if (waited < 0) die("等待服务端进程失败");
        int exit_code = WIFEXITED(status) ? WEXITSTATUS(status) : 1;
        if (WIFEXITED(status) && exit_code == 0) {
            puts("[TerraCore] 服务端已正常停止");
            return 0;
        }
        if (received_signal != 0 ||
            (WIFSIGNALED(status) && (WTERMSIG(status) == SIGINT || WTERMSIG(status) == SIGTERM)) ||
            exit_code == 130 || exit_code == 143) {
            int signal_number = received_signal != 0 ? received_signal :
                (WIFSIGNALED(status) ? WTERMSIG(status) : SIGTERM);
            puts("[TerraCore] 收到终止信号，不自动重启");
            return 128 + signal_number;
        }

        int enabled = 0, max_restarts = 5, delay = 5;
        if (read_management(php, &enabled, &max_restarts, &delay) != 0 || !enabled) {
            fprintf(stderr, "[TerraCore] 服务端异常退出（代码 %d），自动重启未启用\n", exit_code);
            return exit_code == 0 ? 1 : exit_code;
        }
        if (restart_count >= max_restarts) {
            fprintf(stderr, "[TerraCore] 达到最大自动重启次数 %d，停止重启\n", max_restarts);
            return exit_code == 0 ? 1 : exit_code;
        }
        restart_count++;
        fprintf(stderr, "[TerraCore] 服务端异常退出，%d 秒后进行第 %d/%d 次重启\n",
                delay, restart_count, max_restarts);
        struct timespec pause_time = { delay, 0 };
        while (nanosleep(&pause_time, &pause_time) != 0 && errno == EINTR) {
            if (received_signal != 0) {
                puts("[TerraCore] 等待重启期间收到终止信号，取消自动重启");
                return 128 + received_signal;
            }
        }
        if (received_signal != 0) {
            puts("[TerraCore] 收到终止信号，不自动重启");
            return 128 + received_signal;
        }
    }
}

int main(int argc, char **argv) {
    struct utsname system_info;
    if (uname(&system_info) != 0 || strcmp(system_info.sysname, "Linux") != 0 ||
        (strcmp(system_info.machine, "aarch64") != 0 && strcmp(system_info.machine, "arm64") != 0)) {
        die("仅支持 Android/Linux ARM64");
    }
    const char *prefix = getenv("PREFIX");
    if (prefix == NULL || prefix[0] == '\0' || access(prefix, X_OK) != 0) {
        die("未检测到有效的 Termux PREFIX，请在 Termux 中运行");
    }

    char executable[PATH_MAX];
    ssize_t path_length = readlink("/proc/self/exe", executable, sizeof(executable) - 1);
    if (path_length <= 0 || (size_t)path_length >= sizeof(executable) - 1) die("无法定位当前程序");
    executable[path_length] = '\0';
    char *separator = strrchr(executable, '/');
    if (separator == NULL) die("无法定位程序目录");
    *separator = '\0';
    if (chdir(executable) != 0) die("无法进入程序所在目录");

    int lock_fd = open(".terracore-server.lock",
                       O_RDWR | O_CREAT | O_NOFOLLOW | O_CLOEXEC, 0600);
    struct stat lock_info;
    if (lock_fd < 0 || fstat(lock_fd, &lock_info) != 0 ||
        !S_ISREG(lock_info.st_mode) || lock_info.st_uid != geteuid() ||
        fchmod(lock_fd, 0600) != 0) {
        die("启动锁文件不安全或不属于当前用户，拒绝启动");
    }
    if (flock(lock_fd, LOCK_EX | LOCK_NB) != 0) {
        die("检测到 TerraCore 已在运行，拒绝重复启动");
    }

    int self = open("/proc/self/exe", O_RDONLY | O_CLOEXEC);
    if (self < 0) die("无法读取内置安装数据");
    off_t total = lseek(self, 0, SEEK_END);
    unsigned char trailer[16];
    if (total < 16 || read_at_all(self, trailer, sizeof(trailer), total - 16) != 0 ||
        memcmp(trailer + 8, TRAILER, 8) != 0) die("未找到有效的 TerraCore 内置数据");
    unsigned long long payload_length = 0;
    for (int i = 0; i < 8; i++) payload_length = (payload_length << 8) | trailer[i];
    if (payload_length > (unsigned long long)(total - 16)) die("内置安装数据长度无效");
    off_t payload_start = total - 16 - (off_t)payload_length;

    int rootfd = open(".", O_RDONLY | O_DIRECTORY | O_CLOEXEC | O_NOFOLLOW);
    struct stat root_info;
    if (rootfd < 0 || fstat(rootfd, &root_info) != 0 ||
        !S_ISDIR(root_info.st_mode) || root_info.st_uid != geteuid() ||
        (root_info.st_mode & 0022) != 0) {
        die("安装目录必须由当前 Termux 用户拥有，且不能允许组或其他用户写入");
    }
    extract_payload(self, rootfd, payload_start, total - 16);
    close(rootfd);
    close(self);

    if (temporary_core_path[0] == '\0' ||
        access(temporary_core_path, R_OK) != 0 ||
        access("bin/php", X_OK) != 0 || access("php.ini", R_OK) != 0) {
        die("安装后缺少核心文件、PHP 或 php.ini");
    }

    puts("[检查] PHP 7.2.8 ZTS 与必需扩展...");
    if (validate_runtime("./bin/php") != 0) {
        die("PHP 环境检查失败；请检查随包 PHP 7.2.8 ZTS 及其动态链接库");
    }
    puts("[检查] 验证 PHAR 完整性与核心入口...");
    if (validate_phar("./bin/php", temporary_core_path) != 0) {
        die("PHAR 签名或核心入口检查失败");
    }

    if (argc == 2 && strcmp(argv[1], "--check-only") == 0) {
        puts("[完成] 环境检查通过，未启动服务端");
        return 0;
    }
    if (argc == 2 && (strcmp(argv[1], "--help") == 0 || strcmp(argv[1], "-h") == 0)) {
        puts("TerraCore Android ARM64");
        puts("用法：./TerraCore-0.14X-Android-ARM64 [服务端参数]");
        puts("  --check-only  安装缺失文件并检查环境，不启动服务端");
        return 0;
    }

    puts("[启动] 正在启动 TerraCore...");
    return run_server("./bin/php", temporary_core_path, argc, argv);
}
