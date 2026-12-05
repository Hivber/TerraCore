<?php

namespace pocketmine{
	class Server{
		private $dataPath;
		private $logger;
		private $loader;
		public function __construct($dataPath, $logger){
			$this->dataPath = $dataPath;
			$this->logger = $logger;
			$this->loader = new \ServerModFixtureLoader();
		}
		public function getDataPath(){ return $this->dataPath; }
		public function getLogger(){ return $this->logger; }
		public function getLoader(){ return $this->loader; }
	}
}

namespace{
	require __DIR__ . "/../src/pocketmine/mod/ServerMod.php";
	require __DIR__ . "/../src/pocketmine/mod/ServerModManager.php";

	class ServerModFixtureLogger{
		public function info($message){}
		public function warning($message){}
		public function critical($message){}
		public function logException($exception){}
	}

	class ServerModFixtureLoader{
		public $paths = [];
		public function addPath($path, $prepend = false){ $this->paths[] = $path; }
	}

	function serverModFixtureRemoveDirectory($path){
		if(!is_dir($path)){ return; }
		$items = scandir($path);
		foreach($items as $item){
			if($item === "." or $item === ".."){ continue; }
			$target = $path . DIRECTORY_SEPARATOR . $item;
			if(is_dir($target)){ serverModFixtureRemoveDirectory($target); }
			else{ @unlink($target); }
		}
		@rmdir($path);
	}

	$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "terracore-server-mod-test-" . getmypid();
	serverModFixtureRemoveDirectory($root);


	$mods = $root . DIRECTORY_SEPARATOR . "mods";
	@mkdir($mods . DIRECTORY_SEPARATOR . "alpha" . DIRECTORY_SEPARATOR . "src", 0777, true);
	@mkdir($mods . DIRECTORY_SEPARATOR . "beta" . DIRECTORY_SEPARATOR . "src", 0777, true);
	$GLOBALS["server_mod_events"] = [];

	$alphaManifest = [
		"id" => "example:alpha",
		"name" => "Alpha",
		"version" => "1.0.0",
		"api" => "1.0.0",
		"client_compatibility" => "vanilla-pe-0.14",
		"main" => "FixtureAlphaMod",
		"entry" => "src/Main.php",
		"depend" => [],
		"softdepend" => []
	];
	$betaManifest = [
		"id" => "example:beta",
		"name" => "Beta",
		"version" => "1.0.0",
		"api" => "1.0.0",
		"client_compatibility" => "vanilla-pe-0.14",
		"main" => "FixtureBetaMod",
		"entry" => "src/Main.php",
		"depend" => ["example:alpha"],
		"softdepend" => []
	];
	file_put_contents($mods . "/alpha/mod.json", json_encode($alphaManifest));
	file_put_contents($mods . "/beta/mod.json", json_encode($betaManifest));

	file_put_contents($mods . "/alpha/src/Main.php", <<<'PHP'
<?php
class FixtureAlphaMod implements \pocketmine\mod\ServerMod{
	public function onLoad(\pocketmine\Server $server){
		$GLOBALS["server_mod_events"][] = "alpha:load";
		$GLOBALS["server_mod_manager"]->registerService("example:alpha", "example:clock", "1.0.0", new \stdClass());
	}
	public function onEnable(\pocketmine\Server $server){ $GLOBALS["server_mod_events"][] = "alpha:enable"; }
	public function onDisable(\pocketmine\Server $server){ $GLOBALS["server_mod_events"][] = "alpha:disable"; }
}
PHP
	);
	file_put_contents($mods . "/beta/src/Main.php", <<<'PHP'
<?php
class FixtureBetaMod implements \pocketmine\mod\ServerMod{
	public function onLoad(\pocketmine\Server $server){
		if($GLOBALS["server_mod_manager"]->getService("example:clock", "1.0.0") === null){
			throw new \RuntimeException("Dependency service was not registered before dependent Mod onLoad");
		}
		$GLOBALS["server_mod_events"][] = "beta:load";
	}
	public function onEnable(\pocketmine\Server $server){ $GLOBALS["server_mod_events"][] = "beta:enable"; }
	public function onDisable(\pocketmine\Server $server){ $GLOBALS["server_mod_events"][] = "beta:disable"; }
}
PHP
	);

	$gammaArchive = $mods . DIRECTORY_SEPARATOR . "gamma.phar";
	$gammaManifest = [
		"id" => "example:gamma",
		"name" => "Gamma PHAR",
		"version" => "1.0.0",
		"api" => "1.0.0",
		"client_compatibility" => "vanilla-pe-0.14",
		"main" => "FixtureGammaMod",
		"entry" => "src/Main.php",
		"depend" => [],
		"softdepend" => []
	];
	$gammaPhar = new \Phar($gammaArchive);
	$gammaPhar->startBuffering();
	$gammaPhar->addFromString("mod.json", json_encode($gammaManifest));
	$gammaPhar->addFromString("src/Main.php", <<<'PHP'
<?php
class FixtureGammaMod implements \pocketmine\mod\ServerMod{
	public function onLoad(\pocketmine\Server $server){ $GLOBALS["server_mod_events"][] = "gamma:load"; }
	public function onEnable(\pocketmine\Server $server){ $GLOBALS["server_mod_events"][] = "gamma:enable"; }
	public function onDisable(\pocketmine\Server $server){ $GLOBALS["server_mod_events"][] = "gamma:disable"; }
}
PHP
	);
	$gammaPhar->stopBuffering();
	unset($gammaPhar);

	$logger = new ServerModFixtureLogger();
	$server = new \pocketmine\Server($root . DIRECTORY_SEPARATOR, $logger);
	$manager = new \pocketmine\mod\ServerModManager($server);
	$GLOBALS["server_mod_manager"] = $manager;
	$manager->loadAll();

	$expected = ["alpha:load", "beta:load", "gamma:load", "alpha:enable", "beta:enable", "gamma:enable"];
	if($GLOBALS["server_mod_events"] !== $expected){
		throw new \RuntimeException("Server Mod dependency/lifecycle order mismatch: " . json_encode($GLOBALS["server_mod_events"]));
	}
	if(count($manager->getLoadedMods()) !== 3){
		throw new \RuntimeException("Server Mod manager did not report both enabled Mods");
	}
	if($manager->getModDataFolder("example:alpha") === null or !is_dir($manager->getModDataFolder("example:alpha"))){
		throw new \RuntimeException("Server Mod data folder was not created outside the package directory");
	}
	$manager->disableAll();
	$expected = ["alpha:load", "beta:load", "gamma:load", "alpha:enable", "beta:enable", "gamma:enable", "gamma:disable", "beta:disable", "alpha:disable"];
	if($GLOBALS["server_mod_events"] !== $expected){
		throw new \RuntimeException("Server Mod shutdown order mismatch: " . json_encode($GLOBALS["server_mod_events"]));
	}

	if($manager->getService("example:clock", "1.0.0") !== null){
		throw new \RuntimeException("Mod-owned services were not removed during shutdown");
	}

	$brokenRoot = $root . "-broken";
	$brokenMods = $brokenRoot . DIRECTORY_SEPARATOR . "mods" . DIRECTORY_SEPARATOR . "broken";
	@mkdir($brokenMods . DIRECTORY_SEPARATOR . "src", 0777, true);
	$brokenManifest = [
		"id" => "example:broken",
		"name" => "Broken",
		"version" => "1.0.0",
		"api" => "1.0.0",
		"client_compatibility" => "vanilla-pe-0.14",
		"main" => "FixtureBrokenMod",
		"entry" => "src/Main.php",
		"depend" => ["example:missing"]
	];
	file_put_contents($brokenMods . "/mod.json", json_encode($brokenManifest));
	file_put_contents($brokenMods . "/src/Main.php", "<?php class FixtureBrokenMod {}");
	$brokenServer = new \pocketmine\Server($brokenRoot . DIRECTORY_SEPARATOR, $logger);
	$brokenManager = new \pocketmine\mod\ServerModManager($brokenServer);
	$missingDependencyRejected = false;
	try{
		$brokenManager->loadAll();
	}catch(\RuntimeException $e){
		$missingDependencyRejected = strpos($e->getMessage(), "missing dependency") !== false;
	}
	if(!$missingDependencyRejected){
		throw new \RuntimeException("Server Mod loader did not reject a missing hard dependency");
	}


	$loadFailureRoot = $root . "-load-failure";
	$loadFailureMod = $loadFailureRoot . DIRECTORY_SEPARATOR . "mods" . DIRECTORY_SEPARATOR . "loadfailure";
	@mkdir($loadFailureMod . DIRECTORY_SEPARATOR . "src", 0777, true);
	$loadFailureManifest = [
		"id" => "example:loadfailure",
		"name" => "Load failure fixture",
		"version" => "1.0.0",
		"api" => "1.0.0",
		"client_compatibility" => "vanilla-pe-0.14",
		"main" => "FixtureFailingLoadMod",
		"entry" => "src/Main.php",
		"depend" => [],
		"softdepend" => []
	];
	file_put_contents($loadFailureMod . "/mod.json", json_encode($loadFailureManifest));
	file_put_contents($loadFailureMod . "/src/Main.php", <<<'PHP'
<?php
class FixtureFailingLoadMod implements \pocketmine\mod\ServerMod{
	public function onLoad(\pocketmine\Server $server){
		$GLOBALS["server_mod_manager"]->registerService("example:loadfailure", "example:loadfailure-service", "1.0.0", new \stdClass());
		throw new \RuntimeException("intentional load failure");
	}
	public function onEnable(\pocketmine\Server $server){}
	public function onDisable(\pocketmine\Server $server){
		$GLOBALS["server_mod_events"][] = "loadfailure:disable";
	}
}
PHP
	);
	$loadFailureServer = new \pocketmine\Server($loadFailureRoot . DIRECTORY_SEPARATOR, $logger);
	$loadFailureManager = new \pocketmine\mod\ServerModManager($loadFailureServer);
	$GLOBALS["server_mod_manager"] = $loadFailureManager;
	$loadFailureRejected = false;
	try{
		$loadFailureManager->loadAll();
	}catch(\RuntimeException $e){
		$loadFailureRejected = strpos($e->getMessage(), "load failed") !== false;
	}
	if(!$loadFailureRejected){
		throw new \RuntimeException("Server Mod onLoad failure did not abort initialization");
	}
	if($loadFailureManager->getService("example:loadfailure-service", "1.0.0") !== null){
		throw new \RuntimeException("Service registered during failed onLoad survived rollback");
	}
	if(in_array("loadfailure:disable", $GLOBALS["server_mod_events"], true)){
		throw new \RuntimeException("onDisable must not be called for a Mod that never enabled");
	}

	$failureRoot = $root . "-enable-failure";
	$failureMod = $failureRoot . DIRECTORY_SEPARATOR . "mods" . DIRECTORY_SEPARATOR . "failure";
	@mkdir($failureMod . DIRECTORY_SEPARATOR . "src", 0777, true);
	$failureManifest = [
		"id" => "example:failure",
		"name" => "Failure fixture",
		"version" => "1.0.0",
		"api" => "1.0.0",
		"client_compatibility" => "vanilla-pe-0.14",
		"main" => "FixtureFailingEnableMod",
		"entry" => "src/Main.php",
		"depend" => [],
		"softdepend" => []
	];
	file_put_contents($failureMod . "/mod.json", json_encode($failureManifest));
	file_put_contents($failureMod . "/src/Main.php", <<<'PHP'
<?php
class FixtureFailingEnableMod implements \pocketmine\mod\ServerMod{
	public function onLoad(\pocketmine\Server $server){
		$GLOBALS["server_mod_manager"]->registerService("example:failure", "example:failure-service", "1.0.0", new \stdClass());
		$GLOBALS["server_mod_events"][] = "failure:load";
	}
	public function onEnable(\pocketmine\Server $server){
		$GLOBALS["server_mod_events"][] = "failure:enable";
		throw new \RuntimeException("intentional enable failure");
	}
	public function onDisable(\pocketmine\Server $server){
		$GLOBALS["server_mod_events"][] = "failure:disable";
		throw new \RuntimeException("intentional disable failure");
	}
}
PHP
	);
	$failureServer = new \pocketmine\Server($failureRoot . DIRECTORY_SEPARATOR, $logger);
	$failureManager = new \pocketmine\mod\ServerModManager($failureServer);
	$GLOBALS["server_mod_manager"] = $failureManager;
	$enableFailureRejected = false;
	try{
		$failureManager->loadAll();
	}catch(\RuntimeException $e){
		$enableFailureRejected = strpos($e->getMessage(), "enable failed") !== false;
	}
	if(!$enableFailureRejected){
		throw new \RuntimeException("Server Mod enable failure did not abort initialization");
	}
	if($failureManager->getService("example:failure-service", "1.0.0") !== null){
		throw new \RuntimeException("Mod-owned service survived failed disable rollback");
	}
	$failureState = $failureManager->getLoadedMods();
	if(!isset($failureState["example:failure"]) or $failureState["example:failure"]["enabled"] !== false){
		throw new \RuntimeException("Mod remained marked enabled after failed disable callback");
	}
	if(!in_array("failure:disable", $GLOBALS["server_mod_events"], true)){
		throw new \RuntimeException("Failed enable did not attempt onDisable rollback");
	}

	serverModFixtureRemoveDirectory($root);
	serverModFixtureRemoveDirectory($brokenRoot);
	serverModFixtureRemoveDirectory($failureRoot);
	serverModFixtureRemoveDirectory($loadFailureRoot);
	echo "Server Mod loader tests passed\n";
}
