# TerraCore 0.14

TerraCore（泰拉核心）是面向 **Minecraft: Pocket Edition 0.14.x** 的旧版 Bedrock 服务端维护项目。项目以 Genisys / PocketMine 代码为基础，在尽量保留原有协议、服务端行为和插件 API 的前提下，维护适用于指定运行环境的核心、启动器与配置功能。

> **分发包支持范围：Android Termux ARM64。** 当前提供的 PHP 运行环境和启动器针对 Android Termux ARM64 构建。x86 / x86_64、Windows、普通 Linux 发行版及其他 Android 架构均不属于当前分发包支持范围。

TerraCore 是基于上游项目进行维护和修改的衍生项目；品牌名称变化不代表底层协议栈或服务端架构被完全重写。

## 项目状态与支持范围

| 项目 | 状态 |
|---|---|
| Minecraft PE 0.14.x | 目标客户端版本，请使用对应旧版客户端测试 |
| Android Termux ARM64 | 当前分发包支持平台，已完成启动验证 |
| PHP | 随包提供 PHP 7.2.8 CLI、ZTS 与 pthreads 运行环境 |
| x86 / x86_64 | 不支持，启动器会检测并中止 |
| Windows / 普通 Linux | 当前没有对应运行包，未验证 |
| Normal 地形生成器 | 默认使用 |
| Realistic 连续高度图地形 | 实验性，默认关闭 |
| Density3D 三维密度场地形 | 第一阶段实验原型，默认关闭 |
| 插件系统 | 保留原有 Genisys / PocketMine 插件机制 |
| Server Mods | 已实现独立服务端 Mod Loader；实验性开关默认关闭 |
| 末地、红石、第二版僵尸 AI | 需要额外实验性开关，默认关闭 |

**注意：** CI 构建成功只表示自动化构建和静态检查通过，不等于所有插件、地图、设备或游戏内功能均已完成兼容性验证。

## 功能说明

### 基础服务端

- 保留原有 PE 0.14.x 协议目标和 Genisys / PocketMine 核心结构。
- 默认使用原有 Normal 世界生成器。
- 保留原有 Nether 生成器和相关机制；下界默认关闭。
- 保留原有插件目录与插件加载机制。
- 提供 ARM64 环境检查、运行环境检查和启动器。
- 可配置异常退出后的有限次数自动重启。

### 地形生成

- 新增独立 `Density3D` 实验生成器：以 2D 大尺度地貌/气候场控制大陆、山脉、水系和群系，再以 3D Perlin 密度场决定三维空间中的实体岩体。三维噪声使用跨区块一致的 2×4×2 分段采样；山地密度扰动随山地强度增加，洞穴由两个三维噪声场共同裁切，并遵循 `generation.caves` 开关。矿物生成与地下填充材料分开控制。实现采用旧版 PHP 7.2 可用语法与 PocketMine 风格的分段采样/插值。
- 通过 `experimental.density3d-terrain: true` 可让新建默认世界优先使用 `density3d`；默认关闭，不影响已有世界、Normal 或 Realistic。仅建议在独立测试世界验证。
- 当前为第一阶段原型：河湖控制仍是 2D 宏观地貌雕刻，尚未实现完整 3D 水文；洞穴、地表细节、性能和区块连续性仍需实际测试。CI 成功不代表游戏内地形已经验收。

- 新建普通世界默认使用 Normal 生成器。
- 原有 Normal 简易生成器代码完整保留，默认关闭实验性生成器时继续使用。
- Realistic 已完全重写为独立的连续高度图生成器，使用 `experimental.realistic-terrain: true` 启用。
- 新实现直接使用绝对世界坐标计算每个地表柱，避免旧版分块密度网格插值；通过多尺度噪声组合生成大陆、海洋陆架、丘陵、连续山脉群、山脊、山麓、弯曲河道、河谷、内陆湖盆及湖泊出水河道；地表高度在保留小数精度的情况下，使用相邻 1 格采样的 3×3 高斯核平滑，减少坡面量化台阶与单列突变。
- Realistic 使用独立温度、降雨、地形起伏和海岸判定选择扩展的经典 PE 群系：海洋/深海/冻洋、河流/冻河、沙滩/冷沙滩/石滩、沙漠丘陵、森林丘陵、针叶林丘陵、冰山、丛林及丘陵/边缘、黑森林、冷针叶林、巨型针叶林、热带草原及高原、恶地及高原等；群系具有独立地表覆盖、气候颜色和适配旧版方块的植被配置。河道使用长波长域扭曲形成更自然的弯曲路径，并在湖盆雕刻后再次切割河道，使部分河流能够穿过湖盆形成出水连接。新增群系注册只供 Realistic 实验生成器使用，Normal 的原有群系选择与地形行为保持不变。
- `genisys.yml` 中的 `newterrain` 是兼容性预留项，不负责启用 Realistic。
- 地形选项只影响新生成的世界/区块，不会自动转换已经生成的区块。
- 修改生成器设置不会重建旧地图。请使用独立测试世界验证，不要直接在重要存档上试验。

Realistic 属于实验性实现。当前版本增加了独立温度/降雨场、山地生物群系判定、海岸沙滩识别、内陆湖盆雕刻，以及跨区块一致的 3×3 高斯邻域高度平滑。平滑使用相邻 1 格采样，并在过滤完成前保留高度小数精度，以减少山坡量化台阶；采样使用绝对世界坐标，因此跨区块边缘采用相同结果。仍需在 ARM64 设备上验证山脊细节、山坡连续性、海岸线、河流与湖泊连续性、生物群系过渡和区块接缝；旧版 Realistic/GrassMC 密度网格实现已移除。

### 下界与末地

- 下界使用核心原有 Nether 机制；需在 `genisys.yml` 中设置 `nether.allow-nether: true` 才允许加载或生成。
- 末地维度与基础地形生成代码已移植，但属于实验性功能。
- 启用末地必须同时设置：
  - `experimental.yml`：`experimental.ender-dimension: true`
  - `genisys.yml`：`ender.allow-ender: true`
- 末地目前不包含末影龙、末地水晶、完整返回传送门及自动传送门触发流程。玩家传送需要兼容的插件或服务端传送功能。
- 末地的传送和旧客户端区块兼容性尚未全面验证。

### 插件与 Mods

在 `genisys.yml` 中：

- `plugins: true`：按原有机制加载 `plugins/` 目录中的插件。
- `plugins: false`：跳过插件加载，不会删除插件文件。
- `experimental.yml` 中的 `experimental.mods: true/false`：控制独立 Server Mod Loader；默认关闭，开启后从数据目录 `mods/` 加载文件夹 Mod 和 `.phar` Mod。Mod 是受信任的服务器端 PHP 代码，不是沙箱；启用前必须确认来源可信。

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

### 分发包安装

1. 在 Android 设备上安装并初始化 Termux。
2. 下载与当前分支最新成功构建对应的 `TerraCore-0.14X-Termux-ARM64.zip`。
3. 将 ZIP 解压到独立目录，确保 `launcher`、`start.sh`、`PocketMine-MP.phar`、`bin/` 和配置文件位于同一目录。
4. 在 Termux 中进入解压目录并运行：

```bash
chmod +x launcher start.sh install.sh
bash ./launcher --check-only
bash ./launcher
```

首次启动会检查 Android/Linux ARM64、Termux 环境、PHP CLI、ZTS、pthreads 和所需 PHP 扩展。检查失败时请根据控制台提示处理，不要使用 Termux 系统 PHP 8.x 替换随包 PHP。

> **开发分支下载：** `grassmc-newterrain` 每次 push 构建成功后，会自动创建一个独立的 GitHub Pre-release，名称为 `TerraCore 0.14 development build N`，并上传 Termux ARM64 ZIP 与 SHA-256 文件。该开发版不会覆盖 `main` 的正式 Release，也不会被标记为 Latest。下载时请在仓库 Releases 页面选择最新的 `terracore-dev-build-N` 版本。对应直链格式为：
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
| `mods/` | 预留目录，不代表支持加载 Mod |
| `worlds/` | 世界存档目录 |
| `logs/` | 启动器日志目录 |

## 配置文件说明

### `server.properties`

服务端基础属性，例如 `server-port`（默认 UDP 19132）、`max-players`、`gamemode`、`difficulty`、`level-name`、Query 和 RCON。

RCON 默认关闭。只有明确需要时才应启用，并设置独立且足够强的密码；不要公开分享包含 RCON 密码的配置文件。

### `genisys.yml`

用于控制服务端扩展行为，包括天气、玩家机制、生成细节、插件开关、日志、AI、红石、维度和启动器管理设置。

重要区别：

- `newterrain`：预留项，不启用 Realistic。
- `plugins`：实际控制插件加载。
- `experimental.mods`：控制实验性 Server Mod Loader，默认关闭；`genisys.yml` 中的旧 `mods` 项不作为启用开关。
- `nether.allow-nether`：控制原有下界功能。
- `ender.allow-ender`：仅在实验性末地总开关开启后才允许末地初始化。
- `redstone.enable`：仅在实验性红石总开关开启后才允许红石系统启用。
- `ai.zombie: 2`：还需要 AI 总开关及实验性高级僵尸 AI 开关满足条件。

### `pocketmine.yml`

用于配置核心运行参数，例如语言、内存限制、异步任务、网络压缩、区块发送/生成、Tick 和自动更新。不了解参数作用时建议保留默认值；错误设置可能导致内存占用增加、区块加载变慢或服务端不稳定。

### `experimental.yml`

所有实验性开关默认关闭。普通服务器不需要开启任何项目。只有了解对应限制并在独立测试世界中验证后，才建议启用。

| 开关 | 额外条件 | 已知限制与风险 |
|---|---|---|
| `experimental.realistic-terrain` | 无额外配置 | 海陆比例、山脉形态、河谷分布仍需实测 |
| `experimental.mods` | 无额外配置 | 独立服务端 Mod Loader；Mod 是可信 PHP 代码，不是沙箱，加载失败会中止启动 |\n| `experimental.density3d-terrain` | 无额外配置 | 实验性 3D 密度场生成器；完整地形质量、区块连续性和性能仍需实测 |
| `experimental.ender-dimension` | 还需 `ender.allow-ender: true` | 末地内容和传送逻辑不完整 |
| `experimental.advanced-zombie-ai` | 还需 `ai.enable: true` 且 `ai.zombie: 2` | 寻路/行为异常、卡顿或 CPU 开销增加 |
| `experimental.redstone-system` | 还需 `redstone.enable: true` | 电路行为异常、区块 Tick 增加或性能下降 |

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

**启用 Realistic 后旧地图没有变化**

生成器只影响新世界或新生成区块，不会自动重建已有区块。请使用新的测试世界验证。

**设置 mods=true 后没有加载 Mod**

这是预留配置。当前 TerraCore 没有 Mod Loader。

**客户端进入世界时崩溃**

先备份玩家数据与世界，再尝试降低相关区块发送设置或使用独立测试世界复现。不要直接删除正式世界或玩家数据。

## 版权与免责声明

TerraCore 是面向旧版 Minecraft PE 0.14.x 的维护/实验项目。项目保留上游 Genisys / PocketMine 的原有版权与许可声明；本项目新增修改不代表取得 Minecraft 或上游项目的所有权。

本项目按现状提供。不同设备、插件、地图和网络环境可能产生不同结果。请自行备份重要数据，并在正式部署前完成兼容性与压力测试。实验性功能可能造成世界生成异常、性能下降或数据损坏；启用者应自行承担相应风险。
