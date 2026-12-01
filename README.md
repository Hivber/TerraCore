# TerraCore

TerraCore（原 Genisys GrassMC）是面向 **Minecraft: Pocket Edition 0.14.x** 的旧版 Bedrock 服务端改造项目。项目以现有 Genisys / PocketMine 代码为基础，优先保持旧客户端协议与原有服务端行为，并在此基础上维护启动器、配置开关和可选扩展代码。

> **当前定位：ARM64 实验性运行分支。** 当前已在 Android Termux ARM64 环境完成启动验证。x86 / x86_64 暂不支持，启动时会检测架构并明确中止。其他未知架构也会被拒绝。

TerraCore 以原有 Genisys / PocketMine 代码为技术基础，品牌名称与项目标识更新不代表协议栈或底层架构被重写。

## 项目状态

| 项目 | 当前状态 |
|---|---|
| Minecraft PE 0.14.x 协议目标 | 项目目标 |
| Android Termux ARM64 | 已验证启动 |
| x86 / x86_64 | 暂不支持，启动时拒绝 |
| 内置 Normal 地形生成器 | 保留，作为普通世界默认生成器 |
| GrassMC 多噪声地形代码 | 默认关闭；可由 experimental.yml 显式启用新默认世界生成 |
| Plugins 开关 | 已接入插件加载流程 |
| Mods 开关 | 仅预留配置，不存在实际 Mod 加载器 |
| Windows / Linux 其他平台 | 未验证，不承诺可运行 |

## 主要特性与设计

### 1. 架构检测

启动入口 `extracted-source/src/pocketmine/PocketMine.php` 在初始化服务端前读取 PHP 运行环境报告的机器架构：

- `aarch64` / `arm64`：显示 ARM64 检测结果并继续启动。
- `x86_64` / `amd64`、`i386`、`i486`、`i586`、`i686`、`x86`：显示暂不支持 X86 并以非零状态退出。
- 其他未知架构：显示当前架构和仅支持 ARM64 的提示，然后退出。

此检查是启动限制，不代表其他平台在技术上永远无法移植。若未来增加其他平台支持，需要提供匹配平台的 PHP CLI、ZTS/pthreads 及所需扩展，并完成真实启动测试。

### 2. 地形生成器

项目基于 TerraCore 核心，保留原有的 `Normal` 生成器，并保留独立的 GrassMC 生成器源码。

- 新建普通世界默认使用内置 `Normal` 生成器。
- 默认关闭的 `experimental.yml` / `experimental.grassmc-terrain` 可显式允许新建默认世界使用 GrassMC；启用后会在启动日志输出风险警告。
- 旧 `newterrain` 配置项仍为兼容性预留项，不负责启用 GrassMC；请使用独立的 `experimental.yml` 开关。
- 首次运行生成的 `genisys.yml` 默认关闭 `newterrain`、`nether.allow-nether` 和 `ender.allow-ender`；三个选项均为 `false`，不会自动创建实验性地形、下界或末地世界。
- 已生成世界继续依据世界存档记录的生成器信息加载；不要期待修改配置后自动重建旧区块。
- Nether、Flat 等其他生成器按核心原有机制处理。

#### 下界与末地维度

- 下界沿用 TerraCore 原有的 `Nether` 生成器、世界加载和传送逻辑，本次移植不替换它。
- 新增旧版 GenisysPro 风格的 `Ender` 末地地形生成器，并补齐末地生物群系注册和 `DIMENSION_END = 2` 维度标识。
- 配置位于 `genisys.yml` 的 `ender` 节：
  - `allow-ender: false`：默认关闭，不会自动创建末地世界。
  - `allow-ender: true`：还必须在 `experimental.yml` 中启用 `experimental.ender-dimension: true`，随后启动时才会加载/创建末地世界。
  - `level-name: "ender"`：末地世界目录名称。
- 末地生成器名称为 `ender`，使用旧版噪声算法生成中央岛屿和远处岛屿，并生成少量黑曜石柱。
- 当前移植的是末地维度与地形生成基础，不包含末影龙、末地水晶、返回传送门或自动末地传送门触发逻辑。玩家进入末地仍需使用兼容的多世界/传送插件或服务端传送功能。
- 末地生成只影响新生成区块；不要把已有世界目录直接改名为末地世界，除非确认其存档生成器和维度用途。


GrassMC 曾处于实验阶段，测试中出现过地形不连续、柱状地形等异常，因此不作为当前默认生成器，也不建议在重要存档上启用未经验证的实验代码。

### 3. 插件与 Mods 开关

配置位于根目录 `genisys.yml`：

```yaml
# 是否加载 plugins 目录中的插件
plugins: true

# Mods 预留开关；当前没有实际 Mod 加载器
mods: true
```

- `plugins: true`：按服务端原有插件机制加载插件。
- `plugins: false`：跳过插件加载；插件文件仍保留在目录中。
- `mods: true/false`：目前只是预留配置，不会加载或禁用实际 Mod，因为核心尚未实现 Mod 加载器。

插件开关也应作用于插件重载入口；具体运行效果以当前分支源码和实际测试为准。

### 4. 新增的实际配置开关

以下项目已接入源码，默认值保持现有世界行为。地形细分开关只影响**新生成的区块**，不会回头修改已生成区块：

| 配置路径 | 默认值 | 实际作用 |
|---|---:|---|
| `level.daylight-cycle` | `true` | 控制服务端昼夜时间推进；关闭后客户端时间也会冻结，睡觉不会跳过时间 |
| `player.fall-damage` | `true` | 仅控制摔落伤害，不屏蔽攻击、火焰、窒息或虚空伤害 |
| `generation.caves` | `true` | 控制 Normal 生成器的洞穴噪声处理 |
| `generation.ores` | `true` | 控制 Normal 生成器的矿石群生成 |
| `generation.trees` | `true` | 控制生物群系中的树木生成 |
| `server.log-player-events` | `true` | 控制玩家加入/退出的控制台与 server.log 记录 |
| `server.log-commands` | `false` | 记录成功执行的命令名称和执行者；不记录命令参数，避免密码等敏感内容进入日志 |

下列管理设置由 Termux 启动器执行，而不是由 PHP 核心进程自行拉起：

| 配置路径 | 默认值 | 实际作用 |
|---|---:|---|
| `management.auto-restart` | `false` | 进程以非零状态异常退出时，启动器可自动重新启动 |
| `management.max-restarts` | `5` | 连续自动重启次数上限，防止崩溃循环 |
| `management.restart-delay` | `5` | 每次重启前等待秒数，最大限制为 300 秒 |

正常停止（退出代码为 0）不会触发自动重启。自动重启只在通过 `launcher` 启动时生效；直接运行 `start.sh` 或直接执行 PHAR 不会获得启动器的崩溃恢复能力。

当前 Normal 生成器没有独立的村庄、地牢和湖泊生成 Populator，因此不会添加这些没有真实实现的配置项。结构生成仍使用 `server.properties` 中已有的 `generate-structures` 设置。命令方块配置不属于 TerraCore 当前功能范围。

### 5. 实验性开关文件

独立配置文件 `experimental.yml` 集中管理需要额外风险确认的功能。所有开关默认 `false`；每个开关下方都有功能、生效范围和风险注释。

| 配置路径 | 默认值 | 功能与风险 |
|---|---:|---|
| `experimental.grassmc-terrain` | `false` | 允许新建默认世界使用 GrassMC 多噪声地形；可能出现地形断层、异常地貌或生成性能下降 |
| `experimental.ender-dimension` | `false` | 允许末地维度功能；还需 `genisys.yml` 的 `ender.allow-ender: true`，末地内容与传送逻辑尚不完整 |
| `experimental.advanced-zombie-ai` | `false` | 允许 `ai.zombie: 2` 使用未完成的第二版僵尸 AI；可能出现寻路/行为异常及额外 CPU 开销 |
| `experimental.redstone-system` | `false` | 允许 `redstone.enable: true` 启用现有红石系统；可能出现电路异常、区块 Tick 增加或性能下降 |

**启动警告规则：** 服务端读取 `experimental.yml` 后，逐项检查开关。每个已开启的开关都会在启动日志中输出对应风险警告；全部关闭时不输出实验性功能警告。缺失的开关按 `false` 处理。实验性开关在服务端启动时读取；修改后请重启服务端，以确保相关维度、生成器和系统按新设置初始化。

### 6. 配置文件

| 文件 | 用途 |
|---|---|
| `genisys.yml` | 服务端扩展配置，包括地形开发选项、插件/Mods 开关、天气、玩家、红石、AI 和多服设置 |
| `experimental.yml` | 实验性功能开关及逐项风险说明 |
| `pocketmine.yml` | 核心运行配置，包括内存、网络、区块发送/生成、Tick、统计和自动更新 |
| `server.properties` | 服务端基础属性，例如端口、游戏模式、世界名称、最大玩家数 |
| `php.ini` | PHP 运行时配置 |

升级源码不会自动把新增配置写入已有配置文件。请在修改前备份配置，并按需手动合并新选项。

## 运行环境

当前仓库携带的运行环境面向 Termux ARM64 测试。已验证的旧版核心运行时组合为：

- PHP 7.2.8 CLI
- ZTS（线程安全）
- pthreads 扩展
- sockets、curl、yaml、sqlite3、zlib 等服务端所需扩展

服务端源码/PHAR 本身主要是 PHP 代码，但 PHP 可执行文件和原生扩展与 CPU 架构、操作系统及 ABI 有关。不能把 ARM64 的 `bin/php` 直接复制到 x86 设备使用。

## 获取源码

当前开发分支：

```bash
git clone --single-branch -b grassmc-newterrain \
  "https://github.com/Hivber/You-stupid-fucking-asshole-may-your-whole-family-die..git" \
  TerraCore
cd TerraCore
```

## 从源码重新构建 PHAR

当源码有更新时，需要重新构建 PHAR；仅执行 `git pull` 不会自动更新已经存在的 `PocketMine-MP.phar`。

在仓库根目录、且仓库自带 PHP 可正常运行的情况下：

```bash
./bin/php -d phar.readonly=0 -r '
$source = realpath("extracted-source");
$target = getcwd() . "/PocketMine-MP.new.phar";

if ($source === false || !is_file($source . "/src/pocketmine/PocketMine.php")) {
    fwrite(STDERR, "源码入口不存在\\n");
    exit(1);
}

if (file_exists($target)) {
    unlink($target);
}

$phar = new Phar($target);
$phar->buildFromDirectory($source);
$phar->setStub($phar->createDefaultStub("src/pocketmine/PocketMine.php"));
$phar->setSignatureAlgorithm(Phar::SHA256);

echo "PHAR 构建完成\\n";
'
```

确认构建成功后，先备份旧核心，再将新 PHAR 替换为启动器要求的 `PocketMine-MP.phar`。不要在服务器运行时替换核心。

## 启动

在 Termux ARM64 环境中：

```bash
chmod +x launcher start.sh
bash ./launcher
```

如果启动器要求先完成安装向导，请按控制台提示操作。请勿在正式世界目录中进行首次测试；建议使用单独目录和新的世界名称。

## 数据与安全建议

- 定期备份 `worlds/`、`genisys.yml`、`experimental.yml`、`pocketmine.yml`、`server.properties`、白名单和封禁名单。
- 不要把测试世界直接当作正式世界；地形生成器只影响新生成的区块。
- 修改配置前先停止服务器并备份文件。
- 不要在生产环境直接使用未测试的实验性生成器或插件。
- 仓库中若包含示例世界、日志或测试文件，请先确认其用途，不要将其视为用户自己的存档。

## 项目目录概览

```text
.
├── .github/                 # GitHub 工作流
├── bin/                     # 随仓库提供的 PHP 运行环境
├── extracted-source/        # 服务端 PHP 源码
├── plugins/                 # 插件目录（运行时可创建）
├── mods/                    # Mods 预留目录（不代表已有 Mod 加载器）
├── worlds/                  # 世界数据
├── PocketMine-MP.phar       # PHAR 核心包
├── launcher                 # 启动器
├── start.sh                 # 启动脚本
├── genisys.yml              # 服务端扩展配置
├── experimental.yml        # 实验性开关与风险说明
├── pocketmine.yml           # PocketMine 核心配置
├── server.properties        # 服务端基础属性
└── php.ini                  # PHP 配置
```

## 免责声明与兼容性

这是针对旧版 Minecraft PE 0.14.x 的维护/实验项目，不应与现代 Bedrock Dedicated Server 的版本兼容性混为一谈。不同操作系统、CPU 架构、PHP 构建和原生扩展组合都可能影响运行结果。除已明确标注并实际验证的环境外，其他平台均属于未验证状态。

项目修改应尽量保持旧核心原有结构与行为；实验性功能应保持可关闭，避免影响已有世界和基础服务端功能。
