<?php
/*
 * TerraCore branding regression test.
 * Upstream API identifiers and compatibility filenames remain untouched.
 */
$source = file_get_contents(__DIR__ . "/../src/pocketmine/Server.php");
if($source === false){
    fwrite(STDERR, "Unable to read Server.php\n");
    exit(1);
}
$checks = [
    'public server identity' => ['return "TerraCore";', true],
    'TerraCore startup banner' => ['TerraCore §7| §fMinecraft PE 0.14.x Server', true],
    'legacy startup banner removed' => ['Genisys §f是PocketMine-MP的分支', false],
    'TerraCore config log' => ['正在加载 TerraCore 扩展配置...', true],
    'legacy config log removed' => ['正在加载 genisys.yml...', false],
    'legacy plugin-disabled log removed' => ['插件加载已通过 genisys.yml 禁用。', false],
    'legacy experimental warning removed' => ['genisys.yml 的', false],
    'legacy config-update log removed' => ['您的genisys.yml需要更新', false]
];
foreach($checks as $name => $check){
    $found = strpos($source, $check[0]) !== false;
    if($found !== $check[1]){
        fwrite(STDERR, "Branding check failed: " . $name . "\n");
        exit(1);
    }
}
echo "TerraCore branding regression checks passed\n";
