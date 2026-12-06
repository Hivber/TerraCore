# TerraCore 0.14

<p align="center">
  <img src="assets/terracore-logo.png" alt="TerraCore Logo" width="320">
</p>


TerraCore（泰拉核心）是面向 **Minecraft: Pocket Edition 0.14.x** 的旧版 Bedrock 服务端维护项目。项目以 Genisys / PocketMine 代码为基础，在尽量保留原有协议、服务端行为和插件 API 的前提下，维护适用于指定运行环境的核心、启动器与配置功能。

> **分发包支持范围：Android Termux ARM64。** 当前提供的 PHP 运行环境和启动器针对 Android Termux ARM64 构建。x86 / x86_64、Windows、普通 Linux 发行版及其他 Android 架构均不属于当前分发包支持范围。

TerraCore 是基于上游项目进行维护和修改的衍生项目；品牌名称变化不代表底层协议栈或服务端架构被完全重写。

## 项目状态与支持范围

| 项目 | 当前状态 |
|---|---|
| Minecraft PE 0.14.x | 目标客户端版本；需要使用原版旧客户端验证 |
| Windows 10 Edition（PE 0.14.x PC） | 实验性快捷栏兼容开关；默认关闭，尚待真实客户端验收 |
| Android Termux ARM64 | 当前分发包支持平台 |
| PHP | 随包提供 PHP 7.2.8 CLI、ZTS 与 pthreads |
| Normal | 保留的可选旧版生成器 |
| Density3D | 新建默认世界使用的三维密度场生成器 |
| 插件系统 | 保留 Genisys / PocketMine 插件加载机制 |
| Server Mod Loader | 已接入启动流程；实验性开关默认关闭 |
| 末地、红石、第二版僵尸 AI | 受实验性开关控制，默认关闭 |

**验证边界：** CI 成功只表示自动化语法、回归测试、配置和打包检查通过，不代表所有地图、插件、设备或 PE 0.14.3 游戏内行为均已验收。

## 功能说明

### 基础服务端

- 保留 PE 0.14.x 协议目标和 Genisys / PocketMine 核心结构。
- 新建默认世界使用 Density3D；Normal 保留为兼容生成器，可由创建世界的调用方显式指定。
- 保留原有 Nether 生成器；下界默认关闭。
- 保留原有插件目录与插件加载机制。
- 提供 ARM64 环境检查、运行环境检查和启动器。
- 可配置异常退出后的有限次数自动重启。

### 地形生成

- **Density3D 是当前新建默认世界使用的生成器**：地形实体按绝对世界 X/Y/Z 坐标逐格评估密度，并使用三维噪声形成局部起伏、洞穴、地下岩层和含水洞穴。
- 山体密度由大陆/山脉大尺度包络与独立 X/Y/Z 三维山体起伏场共同构成；局部细节场也参与密度计算。三维山体场只叠加到陆地区域，避免把海床抬成悬空噪声层。
- 大尺度大陆性、山脉包络、侵蚀、河流/湖盆强度以及温度/湿度群系场仍包含二维水平气候采样；这些字段与 Y 轴密度公式共同构成三维地形，而不是把所有气候与水文都描述成三维噪声。
- 为避免脱离主体的悬空岩层，生成器按每个 X/Z 柱从下向上确定连续地表岩体；地表以下再按洞穴规则雕刻。它不是允许任意悬空密度岛的无约束体积求解器。
- 洞穴由多个三维噪声场共同形成；地下含水区域使用水位、压力、屏障和储水场决定是否填水。地表河流与湖盆则由独立的水平水文场控制。
- 群系使用 PE 0.14 客户端认识的原版群系/方块 ID；地表覆盖、植被、矿物与结构均须遵守旧客户端协议和 128 格世界高度。
- Normal 生成器保留为可显式选择的兼容选项。Density3D 是当前默认生成路径，不需要通过实验性开关启用。
- 生成器设置只影响新建世界或尚未生成的区块，不会自动重建已有存档。更换生成器前请备份，并使用独立测试世界验证。

Density3D 仍需要在 ARM64 设备和 PE 0.14.3 原版客户端中持续验证地形连续性、山坡形态、洞穴/水体连通性、结构跨区块放置和长时间探索性能。CI 不替代这些实机验收。

### 下界与末地

- 下界使用核心原有 Nether 机制；需在 `genisys.yml` 中设置 `nether.allow-nether: true` 才允许加载或生成。
- 末地维度与基础地形生成代码已移植，但属于实验性功能。
- 启用末地必须同时设置：
  - `experimental.yml`：`experimental.ender-dimension: true`
  - `genisys.yml`：`ender.allow-ender: true`
- 末地目前不包含末影龙、末地水晶、完整返回传送门及自动传送门触发流程。玩家传送需要兼容的插件或服务端传送功能。
- 末地的传送和旧客户端区块兼容性尚未全面验证。

### 插件与 Server Mods

在 `genisys.yml` 中：

- `plugins: true`：按原有机制加载 `plugins/` 目录中的插件。
- `plugins: false`：跳过插件加载，不会删除插件文件。

独立 Server Mod Loader 由 `experimental.yml` 中的 `experimental.mods` 控制，默认关闭。开启后，服务端从数据目录 `mods/` 加载包含 `mod.json` 的文件夹 Mod 和 `.phar` Mod。Mod 支持依赖排序、加载/启用/关闭生命周期和服务注册。

Server Mod 是受信任的服务器端 PHP 代码，不是沙箱；它以服务端进程权限运行。清单错误、缺少依赖、API 不兼容、Mod 加载或启用失败都会中止服务器启动。Mod 不要求玩家安装客户端 Mod；任何新增方块、物品、实体或网络表现都必须使用 PE 0.14 原版客户端能够理解的内容。

插件和 Server Mods 是两套独立扩展机制：插件继续使用原有 PocketMine API；Server Mods 由独立加载器管理。不要将现代客户端未知的自定义内容发送给 PE 0.14 客户端。

插件可能具有独立的版本、协议和运行环境要求。请先在测试服务器验证第三方插件，不要假定所有旧版 PocketMine 插件都能直接运行。

## 获取与安装

当前开发分支源码：

```bash
git clone --single-branch -b grassmc-newterrain \
  "https://github.com/Hivber/TerraCore.git" \
  TerraCore
cd TerraCore
```

源码仓库适合开发者和需要自行检查源码的用户。普通用户应优先使用同一 CI 构建运行生成的 **TerraCore-0.14X-Termux-ARM64.zip** 分发包，不要把源码目录当作已经安装完成的服务器目录。

### 单文件可执行程序（推荐）

CI 会额外构建一个 **`TerraCore-0.14X-Android-ARM64`** 原生 Android ARM64 可执行文件。它内部附带 TerraCore PHAR、PHP 7.2.8 ZTS 运行时及初始配置，不需要先解压 ZIP，也不依赖 Termux 系统 PHP。

将这个文件放入一个独立的服务器目录，在 Termux 中执行：

```bash
chmod +x ./TerraCore-0.14X-Android-ARM64
./TerraCore-0.14X-Android-ARM64 --check-only
./TerraCore-0.14X-Android-ARM64
```

首次运行会将核心和 PHP 运行时释放到该程序所在目录；之后启动会复用已安装文件，检查 PHP 7.2.8 CLI、ZTS、pthreads、sockets、curl、yaml、sqlite3、zlib 后直接启动服务端。传入 `--check-only` 只检查，不启动服务器。请勿删除程序首次运行后生成的 `bin/`、PHAR 或配置文件。

程序只负责补齐缺失文件，不覆盖已存在的配置、世界、插件或 Mods 数据。它是 Android/Termux ARM64 专用 ELF 可执行文件，不是可以脱离 PHP 运行时概念的纯 PHP PHAR；PHP 运行时已内嵌在该单文件中，并在首次启动时释放到程序目录。

#### 单文件启动器安全加固
#### 分发构建的代码混淆与符号精简

Android ARM64 原生启动器在 Release 构建时使用优化、隐藏符号、移除符号表和调试段，并启用栈保护、完整 RELRO、立即绑定及不可执行栈。CI 会检查 ELF 架构、安全段和符号精简结果。

**PHP 核心的限制：** TerraCore 核心仍以 PHP 7.2.8 可执行的 PHAR 形式分发。PHAR 内的 PHP 文件可以被提取和阅读；当前构建没有使用 PHP 加密器或不可逆混淆器，也不会删除 LGPL 和上游版权声明。压缩 PHAR 或将文件藏在单文件 ELF 内都不等于加密。插件、Mods 和调试兼容性优先级高于激进的变量/类名重命名，因此不对公共 API、反射、序列化、自动加载或插件入口做破坏性改名。

此阶段实现的是**原生启动器符号精简与编译期加固**，不是 PHP 源码不可逆保护。不要将其视为防止有权限用户提取 PHAR 的安全边界。

原生启动器会对安装目录和安装目标执行基本安全检查：

- 安装目录必须属于当前 Termux 用户，且不能允许组用户或其他用户写入。
- 启动锁使用禁止跟随符号链接的方式打开，并检查锁文件类型和所有者，避免通过伪造锁文件绕过重复启动保护。
- 已存在的安装目标必须是当前用户拥有的普通文件；拒绝将符号链接或其他用户拥有的文件当作可信运行文件。
- 安装文件通过临时文件写入、同步后再原子替换；配置、世界、插件和 Mods 不属于内嵌安装清单，不会被安装步骤覆盖。
- 关闭信号会转发给服务端子进程；收到终止信号或在自动重启等待期间收到终止信号时，不会继续自动重启。

**安全边界：** 这些措施用于降低误操作、目录替换和异常退出风险，不构成操作系统沙箱，也不能防御已经取得当前 Termux 用户权限的恶意程序。PHP 插件和 Server Mods 是可执行 PHP 代码，拥有服务端进程权限；只安装可信来源的插件和 Mod。分发时应同时校验 Release 提供的 SHA-256 文件，不要运行来源不明或校验失败的可执行文件。

### 启动、关闭与重启教程（单文件版）

以下命令以文件位于 `$HOME/TerraCore-SingleFile-Test-570/` 为例。若你将程序放在其他目录，请先进入实际目录。**每次启动都执行同一个可执行文件，不需要重新下载或重新解压。**

#### 1. 首次启动

```bash
cd "$HOME/TerraCore-SingleFile-Test-570"
chmod 700 ./TerraCore-0.14X-Android-ARM64
./TerraCore-0.14X-Android-ARM64 --check-only
./TerraCore-0.14X-Android-ARM64
```

`--check-only` 只安装缺失的运行文件并检查环境，不会启动游戏服务器。检查通过后，最后一条命令会启动 TerraCore。首次运行会创建初始配置和世界目录；请等待控制台出现 `完成!`，再使用客户端连接设备 IP、UDP 端口 `19132`。

#### 2. 正常关闭服务器

在服务器正在运行的 Termux 控制台中输入：

```text
stop
```

按回车并等待服务器完成保存、关闭并返回 Termux shell 提示符。不要在世界保存过程中直接强制结束 Termux 或杀掉进程，否则可能造成世界数据损坏。

也可以在前台运行时按 `Ctrl+C` 请求中断；优先使用 `stop` 进行正常关服。

#### 3. 关闭后重新启动

服务器完全退出并返回 shell 提示符后，执行：

```bash
cd "$HOME/TerraCore-SingleFile-Test-570"
./TerraCore-0.14X-Android-ARM64
```

这就是日常重启方式。不要再次下载文件，也不要删除程序释放的 `bin/`、PHAR、配置、`worlds/`、`plugins/` 或 `mods/` 目录。重新启动时程序会检查运行环境，然后启动服务器。

#### 4. 再次检查但不启动

需要单独检查 PHP、扩展和核心文件时：

```bash
cd "$HOME/TerraCore-SingleFile-Test-570"
./TerraCore-0.14X-Android-ARM64 --check-only
```

检查完成后程序会退出，不会占用游戏端口，也不会启动世界。

#### 5. 重启前后注意事项

- 必须等上一次服务器完全退出后再执行启动命令；不要同时运行两个实例，否则可能争用 UDP 19132 和世界存档。
- 保留首次运行生成的配置、世界、插件、Mods 和 PHP 运行时目录。
- 修改配置后，先用 `stop` 正常关闭，再重新运行单文件程序；部分配置不会在运行中自动生效。
- 更新单文件版本前先正常关服，并备份 `worlds/`、配置文件、插件及 Mods 数据。
- 如果 Termux 关闭或 Android 系统回收了进程，重新打开 Termux 后进入原目录，再执行同一条启动命令即可；若上一次异常退出，先确认没有残留服务端进程再启动。

### 传统 ZIP 分发包

需要手动管理文件或进行开发调试时，仍可下载 `TerraCore-0.14X-Termux-ARM64.zip`，解压后运行：

```bash
bash ./launcher --check-only
bash ./launcher
```

ZIP 启动器和单文件程序使用同一套 PHP 7.2.8 ZTS 运行环境要求。不要使用 Termux 系统 PHP 8.x 替换随包 PHP。

> **开发分支下载：** `grassmc-newterrain` 每次 push 构建成功后，会自动创建一个独立的 GitHub Pre-release，名称为 `TerraCore 0.14 development build N`，并上传 Termux ARM64 ZIP、单文件 Android ARM64 可执行程序及各自的 SHA-256 文件。该开发版不会覆盖 `main` 的正式 Release，也不会被标记为 Latest。下载时请在仓库 Releases 页面选择最新的 `terracore-dev-build-N` 版本。对应直链格式为：
>
> `https://github.com/Hivber/TerraCore/releases/download/terracore-dev-build-N/TerraCore-0.14X-Termux-ARM64.zip`
>
> 将 URL 中的 `N` 替换为该次成功构建的实际 run number。CI 的 Actions Artifact 仍会保留一段时间，但普通 Termux 用户应优先下载 Pre-release 附件。

## 首次启动与目录说明

首次启动前建议将分发包放在一个新的、独立的服务器目录中。启动后服务端会创建或使用世界数据、日志及运行配置。

| 文件/目录 | 用途 |
|---|---|
| `launcher` | 环境检查、启动和可选异常退出恢复 |
| `start.sh` | 调用随包 PHP 启动服务端核心 |
| `PocketMine-MP.phar` | 服务端核心程序 |
| `bin/` | 随包 PHP 运行环境及相关文件 |
| `php.ini` | 随包 PHP 配置 |
| `server.properties` | 端口、游戏模式、世界名称、玩家数量等基础属性 |
| `genisys.yml` | TerraCore 扩展配置 |
| `pocketmine.yml` | PocketMine 核心运行配置 |
| `experimental.yml` | 实验性功能开关及风险说明 |
| `plugins/` | 第三方插件目录 |
| `mods/` | Server Mod Loader 的文件夹 Mod / PHAR 目录（需启用实验性开关） |
| `worlds/` | 世界存档目录 |
| `logs/` | 启动器日志目录 |

## 配置文件说明

### `server.properties`

服务端基础属性，例如 `server-port`（默认 UDP 19132）、`max-players`、`gamemode`、`difficulty`、`level-name`、Query 和 RCON。

RCON 默认关闭。只有明确需要时才应启用，并设置独立且足够强的密码；不要公开分享包含 RCON 密码的配置文件。

### `genisys.yml`

用于控制服务端扩展行为，包括天气、玩家机制、生成细节、插件开关、日志、AI、红石、维度和启动器管理设置。

重要区别：

- `newterrain`：兼容性预留项，不控制当前 Density3D 默认生成器。
- `plugins`：实际控制插件加载。
- `experimental.mods`：控制实验性 Server Mod Loader，默认关闭；`genisys.yml` 中的旧 `mods` 项不作为启用开关。
- `nether.allow-nether`：控制原有下界功能。
- `ender.allow-ender`：仅在实验性末地总开关开启后才允许末地初始化。
- `redstone.enable`：仅在实验性红石总开关开启后才允许红石系统启用。
- `ai.zombie: 2`：还需要 AI 总开关及实验性高级僵尸 AI 开关满足条件。

### `pocketmine.yml`

用于配置核心运行参数，例如语言、内存限制、异步任务、网络压缩、区块发送/生成、Tick 和自动更新。不了解参数作用时建议保留默认值；错误设置可能导致内存占用增加、区块加载变慢或服务端不稳定。

### `experimental.yml`

实验性功能开关默认关闭。Density3D 是新建默认世界的常规生成路径，不属于实验性开关；`newterrain` 是兼容性预留项，不负责选择生成器。

| 开关 | 额外条件 | 已知限制与风险 |
|---|---|---|
| `experimental.mods` | 无额外配置 | 独立服务端 Mod Loader；Mod 是受信任的 PHP 代码，不是沙箱；加载失败会中止启动 |
| `experimental.php-plugin-compatibility` | 无额外配置 | 仅转换明确支持的 PHP 语法；不能补齐新版 PHP API/扩展差异，失败会中止启动 |
| `experimental.ender-dimension` | 还需 `ender.allow-ender: true` | 末地内容和传送逻辑不完整 |
| `experimental.advanced-zombie-ai` | 还需 `ai.enable: true` 且 `ai.zombie: 2` | 寻路/行为异常、卡顿或 CPU 开销增加 |
| `experimental.redstone-system` | 还需 `redstone.enable: true` | 电路行为异常、区块 Tick 增加或性能下降 |
| `experimental.windows10-client-compatibility` | 无额外配置 | 使用 Genisys 快捷栏槽位映射；旧登录包无法可靠识别平台，启用后会影响所有玩家的该协议路径，需分别测试 PC 与移动端 |
| `experimental.save-encryption` | 无额外配置 | 完整世界与玩家存档认证加密；密钥明文保存在服务端同目录，丢失且无备份将永久无法恢复存档 |


#### Windows 10 Edition（早期 Windows PC 基岩版）实验兼容

TerraCore 保留 PE 0.14.x 原生协议路径。可在 `experimental.yml` 中手动开启：

```yaml
experimental:
  windows10-client-compatibility: true
```

该开关仅启用 Genisys 的 `MOB_EQUIPMENT` 快捷栏槽位映射处理，不会升级协议版本，也不会让现代 Bedrock 客户端获得兼容。由于 PE 0.14 登录数据没有可靠的平台标识，启用后该处理会作用于所有玩家；默认必须保持 `false`。建议先备份存档，在独立测试服务器上验证 Windows PC 的登录、快捷栏切换、背包、物品使用，并回归 Android/iOS PE 0.14.3。修改后完全重启服务器。

只要任意实验性开关开启，启动日志就会输出相应风险警告；全部关闭时不会输出实验性功能警告。修改实验性开关后必须完全重启服务端，插件重载不会重新初始化维度、生成器或相关系统。

## 启动器管理设置

`genisys.yml` 的 `management` 设置由 `launcher` 读取：

- `auto-restart: false`：默认不自动重启异常退出的服务端。
- `max-restarts: 5`：连续自动重启次数上限。
- `restart-delay: 5`：重启前等待秒数。

只有通过 `launcher` 启动时，这些自动重启设置才生效。正常停止和 Ctrl+C 不会触发自动重启；直接执行 PHAR 不会获得启动器的恢复功能。

## 运行环境与兼容性

当前 ARM64 分发包包含 PHP 7.2.8 CLI、ZTS、pthreads，以及服务端需要的 sockets、curl、yaml、sqlite3、zlib 等扩展。

- 仅支持 Android Termux ARM64 分发环境。
- 不支持将随包 PHP 二进制直接复制到 x86/x86_64 或其他操作系统。
- 不建议使用系统 PHP 8.x 替换随包运行时；旧核心依赖旧版 PHP 与 pthreads 环境。
- 服务器端口默认是 UDP 19132。需要外网玩家连接时，还需正确配置 UDP 端口转发和防火墙。
- 不承诺现代 Bedrock 客户端能够连接；项目目标是旧版 PE 0.14.x。

## 更新与备份

更新核心前：

1. 正常停止服务器。
2. 备份 `worlds/`、`genisys.yml`、`experimental.yml`、`pocketmine.yml`、`server.properties`、插件数据及白名单/封禁名单。
3. 使用对应版本的 PHAR 和 SHA-256 文件。
4. 验证校验值后再替换核心。
5. 更新后先在备份副本或测试目录启动，确认无误再用于正式服务器。

`install.sh` 用于安装最新 Release 中的 PHAR，并会先校验 SHA-256、备份旧 PHAR；它不会覆盖世界、配置、插件或 Mods 目录。开发分支 CI Artifact 不属于 Release，因此不能假定该脚本会安装开发分支最新构建。

## 常见问题

**启动器提示不支持当前平台**

当前分发包只支持 Android Termux ARM64。请确认设备架构为 `aarch64` / `arm64`，并且是在 Termux 环境中运行。

**修改配置后功能没有变化**

确认配置项名称、缩进和依赖开关是否正确。部分功能只在启动时读取；实验性开关必须完全重启服务端。

**更换生成器后旧地图没有变化**

生成器只影响新世界或新生成区块，不会自动重建已有区块。请使用新的测试世界验证。

**设置 mods 后没有加载 Mod**

请确认修改的是 `experimental.yml` 中的 `experimental.mods: true`，而不是 `genisys.yml` 中的旧 `mods` 项；修改后必须完全重启服务器。

**客户端进入世界时崩溃**

先备份玩家数据与世界，再尝试降低相关区块发送设置或使用独立测试世界复现。不要直接删除正式世界或玩家数据。

## 版权与免责声明

TerraCore 是面向旧版 Minecraft PE 0.14.x 的维护/实验项目。项目保留上游 Genisys / PocketMine 的原有版权与许可声明；本项目新增修改不代表取得 Minecraft 或上游项目的所有权。

本项目按现状提供。不同设备、插件、地图和网络环境可能产生不同结果。请自行备份重要数据，并在正式部署前完成兼容性与压力测试。实验性功能可能造成世界生成异常、性能下降或数据损坏；启用者应自行承担相应风险。
