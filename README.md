# TerraCore

TerraCore（原 Genisys GrassMC）是面向 **Minecraft: Pocket Edition 0.14.x** 的旧版 Bedrock 服务端维护与实验项目。项目以现有 Genisys / PocketMine 代码为基础，优先保持旧客户端协议和原有服务端行为，并在此基础上维护启动器、配置开关及可选扩展代码。

> **当前定位：ARM64 Termux 实验性运行分支。** 已在 Android Termux ARM64 环境完成启动验证。x86 / x86_64 暂不支持；其他未知架构也会被启动检查拒绝。

TerraCore 以原有 Genisys / PocketMine 代码为技术基础，品牌名称与项目标识更新不代表协议栈或底层架构被重写。

## 项目状态

| 项目 | 当前状态 |
|---|---|
| Minecraft PE 0.14.x | 项目目标版本 |
| Android Termux ARM64 | 已验证启动 |
| x86 / x86_64 | 暂不支持，启动时拒绝 |
| 内置 Normal 地形生成器 | 保留，普通新世界默认使用 |
| GrassMC 实验性地形生成器 | 源码保留，自动切换已禁用 |
| Plugins 配置开关 | 已接入插件加载流程 |
| Mods 配置开关 | 仅预留配置，尚无实际 Mod 加载器 |
| 其他操作系统 / CPU | 未验证，不承诺可运行 |

## 主要功能与设计

### 1. CPU 架构检测

启动入口 `extracted-source/src/pocketmine/PocketMine.php` 会读取 PHP 报告的机器架构：

- `aarch64` / `arm64`：允许继续启动。
- `x86_64` / `amd64`、`i386`、`i486`、`i586`、`i686`、`x86`：提示暂不支持并退出。
- 其他未知架构：提示当前仅支持 ARM64 并退出。

这属于当前分支的启动限制。未来如需移植到其他平台，需要提供匹配平台的 PHP CLI、ZTS/pthreads 和所需扩展，并完成实际测试。

### 2. 地形生成器

项目基于 TerraCore 核心，保留原有的 `Normal` 生成器，同时保留 GrassMC 生成器源码。

- 新建普通世界当前使用内置 `Normal` 生成器。
- 实验性地形生成器自动替换 Normal 的逻辑已禁用。
- `newterrain` 配置项暂时保留，但目前不能通过它启用 GrassMC。
- 已生成世界按世界存档中记录的生成器和区块数据继续加载；修改配置不会自动重建旧区块。
- 不建议在重要存档上测试未经验证的实验性生成器。

### 3. Plugins 与 Mods 开关

根目录 `genisys.yml` 中可配置：

```yaml
plugins: true
mods: true
```

- `plugins: true`：按服务端原有机制加载 `plugins/` 目录中的插件。
- `plugins: false`：跳过插件加载，插件文件不会因此被删除。
- `mods: true/false`：目前仅为预留配置。核心尚无实际 Mod 加载器，因此该选项暂不加载或管理 Mod。

已有配置文件不会因更新源码而自动增加新配置键；需要时请手动合并，并在修改前备份。

### 4. 主要配置文件

| 文件 | 用途 |
|---|---|
| `genisys.yml` | 服务端扩展配置、插件开关及其他扩展选项 |
| `pocketmine.yml` | 核心运行配置，如内存、网络、区块、Tick 等 |
| `server.properties` | 端口、游戏模式、世界名称、最大玩家数等基础属性 |
| `php.ini` | PHP 运行时配置 |

## 运行环境

当前测试环境为 Android Termux ARM64，使用仓库提供的旧版 PHP 运行时：

- PHP 7.2.8 CLI
- ZTS（线程安全）
- pthreads 扩展
- 以及服务端运行所需的 PHP 扩展

不要将 ARM64 的 PHP 可执行文件或原生扩展直接复制到 x86 设备。Termux 系统自带的其他 PHP 版本也不一定兼容此旧核心。

## 获取源码

当前开发分支为 `grassmc-newterrain`：

```bash
git clone --single-branch -b grassmc-newterrain \
  "https://github.com/Hivber/You-stupid-fucking-asshole-may-your-whole-family-die..git" \
  TerraCore
cd TerraCore
```

## 启动服务端

在已准备好仓库运行环境的 Termux ARM64 设备上：

```bash
chmod +x launcher start.sh
bash ./launcher
```

首次启动如出现安装向导，请按控制台提示完成配置。建议先使用独立测试目录和新世界名称，不要直接拿正式世界做首次测试。

## 从源码重新构建 PHAR

源码更新后，现有 `PocketMine-MP.phar` 不会自动更新。需要在停止服务器后重新构建：

```bash
./bin/php -d phar.readonly=0 -r '
$source = realpath("extracted-source");
$target = getcwd() . "/PocketMine-MP.new.phar";
if ($source === false || !is_file($source . "/src/pocketmine/PocketMine.php")) {
    fwrite(STDERR, "源码入口不存在\\n");
    exit(1);
}
if (file_exists($target)) unlink($target);
$phar = new Phar($target);
$phar->buildFromDirectory($source);
$phar->setStub($phar->createDefaultStub("src/pocketmine/PocketMine.php"));
$phar->setSignatureAlgorithm(Phar::SHA256);
echo "PHAR 构建完成\\n";
'
```

构建成功后，先备份原有核心，再替换为新 PHAR。不要在服务器运行期间替换核心文件。

## 目录概览

```text
.
├── .github/                 # GitHub 工作流
├── bin/                     # PHP 运行环境
├── extracted-source/        # 服务端 PHP 源码
├── plugins/                 # 插件目录
├── mods/                    # Mods 预留目录
├── worlds/                  # 世界数据
├── PocketMine-MP.phar       # 服务端核心
├── launcher                 # 启动器
├── start.sh                 # 启动脚本
├── genisys.yml              # 服务端扩展配置
├── pocketmine.yml           # PocketMine 核心配置
├── server.properties        # 服务端基础属性
└── php.ini                  # PHP 配置
```

## 数据备份与注意事项

- 定期备份 `worlds/`、配置文件、白名单和封禁名单。
- 修改配置或更新核心前先停止服务器并备份。
- 地形生成器只影响新生成的区块，不能依靠切换配置修复已有区块。
- 不要在生产世界中直接测试实验性生成器或来源不明的插件。
- 源码更新与 PHAR 更新是两个独立步骤；仅执行 `git pull` 不会替换正在运行的核心。

## 免责声明

本项目针对旧版 Minecraft PE 0.14.x，不应与现代 Bedrock Dedicated Server 的版本兼容性混为一谈。除明确标注并实际验证的环境外，其他系统、CPU 架构及 PHP 构建均属于未验证状态。实验性功能可能存在缺陷，请在独立测试环境中使用并自行保留备份。
