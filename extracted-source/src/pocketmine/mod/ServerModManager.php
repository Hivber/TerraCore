<?php

/*
 * TerraCore Server Mod Loader
 * Target runtime: PHP 7.2.8.
 */

namespace pocketmine\mod;

use pocketmine\Server;

/**
 * Discovers, validates, orders and manages trusted server Mods.
 *
 * Supported packages:
 * - Directory: mods/<mod-id>/mod.json
 * - PHAR:      mods/<mod-id>.phar containing mod.json
 *
 * A Mod is trusted PHP code, not a sandboxed extension.
 */
class ServerModManager{

	const API_VERSION = "1.0.0";

	/** @var Server */
	private $server;

	/** @var string */
	private $directory;

	/** @var array */
	private $descriptions = [];

	/** @var array */
	private $instances = [];

	/** @var array */
	private $loadOrder = [];

	/** @var array */
	private $services = [];

	/** @var array */
	private $serviceOwners = [];

	/** @var bool */
	private $loaded = false;

	/** @var bool */
	private $enabled = false;

	public function __construct(Server $server){
		$this->server = $server;
		$this->directory = rtrim($server->getDataPath(), "/\\") . DIRECTORY_SEPARATOR . "mods" . DIRECTORY_SEPARATOR;
	}

	/**
	 * Scans and starts all installed Mods. Any invalid package or lifecycle
	 * failure aborts startup rather than leaving a partially initialized server.
	 *
	 * @throws \RuntimeException
	 */
	public function loadAll(){
		if($this->loaded){
			throw new \RuntimeException("Server Mods have already been loaded");
		}
		$this->loaded = true;

		if(!is_dir($this->directory) and !@mkdir($this->directory, 0777, true) and !is_dir($this->directory)){
			throw new \RuntimeException("Cannot create server Mod directory: " . $this->directory);
		}

		$this->server->getLogger()->info("[ServerMods] Scanning " . $this->directory);
		$this->discover();
		if(count($this->descriptions) === 0){
			$this->server->getLogger()->info("[ServerMods] No server Mods found.");
			return;
		}

		$this->loadOrder = $this->resolveLoadOrder();
		$this->server->getLogger()->info("[ServerMods] Resolved load order: " . implode(", ", $this->loadOrder));

		try{
			foreach($this->loadOrder as $id){
				$this->loadOne($id);
			}
			foreach($this->loadOrder as $id){
				$this->enableOne($id);
			}
			$this->enabled = true;
		}catch(\Throwable $e){
			$this->disableAll();
			throw $e;
		}
		$this->server->getLogger()->info("[ServerMods] Successfully enabled " . count($this->instances) . " server Mod(s).");
	}

	/**
	 * @throws \RuntimeException
	 */
	private function discover(){
		$entries = @scandir($this->directory);
		if($entries === false){
			throw new \RuntimeException("Cannot read server Mod directory: " . $this->directory);
		}

		foreach($entries as $entry){
			if($entry === "." or $entry === ".."){
				continue;
			}
			$path = $this->directory . $entry;
			if(is_dir($path) and is_file($path . DIRECTORY_SEPARATOR . "mod.json")){
				$this->registerPackage($path, false);
			}elseif(is_file($path) and strtolower(pathinfo($path, PATHINFO_EXTENSION)) === "phar"){
				$this->registerPackage($path, true);
			}
		}
	}

	/**
	 * @param string $path
	 * @param bool $isPhar
	 * @throws \RuntimeException
	 */
	private function registerPackage($path, $isPhar){
		$manifestPath = $isPhar ? "phar://" . $path . "/mod.json" : $path . DIRECTORY_SEPARATOR . "mod.json";
		$raw = @file_get_contents($manifestPath);
		if($raw === false){
			throw new \RuntimeException("Cannot read Mod manifest: " . $path);
		}
		$manifest = json_decode($raw, true);
		if(!is_array($manifest) or json_last_error() !== JSON_ERROR_NONE){
			throw new \RuntimeException("Invalid mod.json in " . $path . ": " . json_last_error_msg());
		}

		$required = ["id", "name", "version", "api", "main", "entry", "client_compatibility"];
		foreach($required as $key){
			if(!isset($manifest[$key]) or !is_string($manifest[$key]) or trim($manifest[$key]) === ""){
				throw new \RuntimeException("Mod manifest " . $path . " is missing required string field '" . $key . "'");
			}
		}

		if(!preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/', $manifest["version"])){
			throw new \RuntimeException("Mod " . $manifest["id"] . " has an invalid semantic version: " . $manifest["version"]);
		}

		if($manifest["client_compatibility"] !== "vanilla-pe-0.14"){
			throw new \RuntimeException("Mod " . $manifest["id"] . " is not declared compatible with the unmodified PE 0.14 client");
		}

		$id = strtolower($manifest["id"]);
		if(!preg_match('/^[a-z0-9][a-z0-9_.-]*:[a-z0-9][a-z0-9_.-]*$/', $id)){
			throw new \RuntimeException("Invalid namespaced Mod ID '" . $manifest["id"] . "' in " . $path);
		}
		if(isset($this->descriptions[$id])){
			throw new \RuntimeException("Duplicate server Mod ID '" . $id . "'");
		}
		if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $manifest["main"])){
			throw new \RuntimeException("Invalid main class name for Mod " . $id);
		}
		if(stripos($manifest["main"], "pocketmine\\") === 0 or stripos($manifest["main"], "spl\\") === 0){
			throw new \RuntimeException("Mod " . $id . " cannot declare its main class inside a reserved server namespace");
		}
		if(!$this->isSafeRelativePath($manifest["entry"])){
			throw new \RuntimeException("Unsafe entry path for Mod " . $id);
		}
		if(!$this->isApiCompatible($manifest["api"])){
			throw new \RuntimeException("Mod " . $id . " requires incompatible Server Mod API " . $manifest["api"] . "; current API is " . self::API_VERSION);
		}

		$depend = isset($manifest["depend"]) ? $manifest["depend"] : [];
		$softDepend = isset($manifest["softdepend"]) ? $manifest["softdepend"] : [];
		if(!is_array($depend) or !is_array($softDepend)){
			throw new \RuntimeException("Mod dependencies must be arrays: " . $id);
		}
		foreach(array_merge($depend, $softDepend) as $dependency){
			if(!is_string($dependency) or !preg_match('/^[a-z0-9][a-z0-9_.-]*:[a-z0-9][a-z0-9_.-]*$/', strtolower($dependency))){
				throw new \RuntimeException("Invalid dependency declaration in Mod " . $id);
			}
		}

		$entryPath = $isPhar ? "phar://" . $path . "/" . $manifest["entry"] : $path . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $manifest["entry"]);
		if(!is_file($entryPath)){
			throw new \RuntimeException("Mod entry file does not exist for " . $id . ": " . $manifest["entry"]);
		}

		$this->descriptions[$id] = [
			"id" => $id,
			"name" => $manifest["name"],
			"version" => $manifest["version"],
			"api" => $manifest["api"],
			"main" => $manifest["main"],
			"entry" => $entryPath,
			"package" => $path,
			"depend" => array_values(array_map("strtolower", $depend)),
			"softdepend" => array_values(array_map("strtolower", $softDepend)),
			"description" => isset($manifest["description"]) ? (string) $manifest["description"] : "",
			"authors" => isset($manifest["authors"]) ? (array) $manifest["authors"] : []
		];
		$this->server->getLogger()->info("[ServerMods] Discovered " . $id . " v" . $manifest["version"]);
	}

	private function isSafeRelativePath($path){
		if($path === "" or strpos($path, "\\") !== false or $path[0] === "/" or preg_match('/^[A-Za-z]:/', $path)){
			return false;
		}
		$parts = explode("/", $path);
		foreach($parts as $part){
			if($part === "" or $part === "." or $part === ".."){
				return false;
			}
		}
		return true;
	}

	private function isApiCompatible($api){
		if(!preg_match('/^(0|[1-9][0-9]*)\\.(0|[1-9][0-9]*)\\.(0|[1-9][0-9]*)$/', $api)){
			return false;
		}
		$required = array_map("intval", explode(".", $api));
		$current = array_map("intval", explode(".", self::API_VERSION));
		return $required[0] === $current[0] and version_compare($api, self::API_VERSION, "<=");
	}

	/**
	 * @return string[]
	 */
	private function resolveLoadOrder(){
		foreach($this->descriptions as $id => $description){
			foreach($description["depend"] as $dependency){
				if(!isset($this->descriptions[$dependency])){
					throw new \RuntimeException("Mod " . $id . " requires missing dependency " . $dependency);
				}
			}
		}

		$state = [];
		$order = [];
		$visit = function($id, $hard = true) use (&$visit, &$state, &$order){
			if(isset($state[$id])){
				if($state[$id] === 1){
					if($hard){
						throw new \RuntimeException("Circular hard server Mod dependency detected at " . $id);
					}
					return;
				}
				return;
			}
			$state[$id] = 1;
			foreach($this->descriptions[$id]["depend"] as $dependency){
				$visit($dependency, true);
			}
			foreach($this->descriptions[$id]["softdepend"] as $dependency){
				if(isset($this->descriptions[$dependency])){
					$visit($dependency, false);
				}
			}
			$state[$id] = 2;
			$order[] = $id;
		};

		foreach(array_keys($this->descriptions) as $id){
			$visit($id);
		}
		return $order;
	}

	private function loadOne($id){
		$description = $this->descriptions[$id];
		$this->server->getLogger()->info("[ServerMods] Loading " . $id . "...");
		try{
			$autoloadRoot = is_file($description["package"]) ? "phar://" . $description["package"] : $description["package"];
			$this->server->getLoader()->addPath($autoloadRoot);
			$class = $description["main"];
			if(class_exists($class, false) or interface_exists($class, false) or trait_exists($class, false)){
				throw new \RuntimeException("Main class is already declared by another package: " . $class);
			}
			require_once $description["entry"];
			if(!class_exists($class, true)){
				throw new \RuntimeException("Main class was not declared: " . $class);
			}
			if(!is_subclass_of($class, ServerMod::class)){
				throw new \RuntimeException("Main class must implement " . ServerMod::class);
			}
			$reflection = new \ReflectionClass($class);
			$classFile = $reflection->getFileName();
			if($classFile === false or strpos($classFile, $autoloadRoot) !== 0){
				throw new \RuntimeException("Main class was not loaded from its own Mod package: " . $class);
			}
			$instance = new $class();
			$dataRoot = rtrim($this->server->getDataPath(), "/\\") . DIRECTORY_SEPARATOR . "mod-data" . DIRECTORY_SEPARATOR;
			$dataFolder = $dataRoot . str_replace(":", "_", $id) . DIRECTORY_SEPARATOR;
			if(!is_dir($dataFolder) and !@mkdir($dataFolder, 0777, true) and !is_dir($dataFolder)){
				throw new \RuntimeException("Cannot create Mod data directory: " . $dataFolder);
			}
			$this->instances[$id] = [
				"instance" => $instance,
				"enabled" => false,
				"dataFolder" => $dataFolder
			];
			$instance->onLoad($this->server);
		}catch(\Throwable $e){
			throw new \RuntimeException("Server Mod load failed: " . $id . " (" . $description["package"] . "): " . $e->getMessage(), 0, $e);
		}
	}

	private function enableOne($id){
		$instance = $this->instances[$id]["instance"];
		$this->server->getLogger()->info("[ServerMods] Enabling " . $id . "...");
		try{
			$this->instances[$id]["enabled"] = true;
			$instance->onEnable($this->server);
		}catch(\Throwable $e){
			throw new \RuntimeException("Server Mod enable failed: " . $id . ": " . $e->getMessage(), 0, $e);
		}
	}

	/**
	 * Registers a namespaced service for PHP Plugins and other Mods.
	 * Service IDs are globally unique and cannot be overwritten.
	 *
	 * @param string $ownerModId
	 * @param string $serviceId
	 * @param mixed $service
	 * @return void
	 */
	public function registerService($ownerModId, $serviceId, $apiVersion, $service){
		$ownerModId = strtolower($ownerModId);
		$serviceId = strtolower($serviceId);
		if(!isset($this->instances[$ownerModId])){
			throw new \InvalidArgumentException("Unknown service owner Mod: " . $ownerModId);
		}
		if(!preg_match('/^[a-z0-9][a-z0-9_.-]*:[a-z0-9][a-z0-9_.-]*$/', $serviceId)){
			throw new \InvalidArgumentException("Service ID must be namespaced: " . $serviceId);
		}
		if(!is_string($apiVersion) or !preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/', $apiVersion)){
			throw new \InvalidArgumentException("Service API version must use semantic version format: " . $serviceId);
		}
		if(isset($this->services[$serviceId][$apiVersion])){
			throw new \InvalidArgumentException("Duplicate Server Mod service API: " . $serviceId . "@" . $apiVersion);
		}
		$this->services[$serviceId][$apiVersion] = $service;
		$this->serviceOwners[$serviceId][$apiVersion] = $ownerModId;
	}

	/**
	 * Retrieves an exact service API version. Callers must declare the API
	 * version they were built against; no implicit version substitution occurs.
	 *
	 * @param string $serviceId
	 * @param string $apiVersion
	 * @return mixed|null
	 */
	public function getService($serviceId, $apiVersion){
		$serviceId = strtolower($serviceId);
		return isset($this->services[$serviceId][$apiVersion]) ? $this->services[$serviceId][$apiVersion] : null;
	}

	/**
	 * @return array
	 */
	public function getLoadedMods(){
		$result = [];
		foreach($this->loadOrder as $id){
			if(isset($this->instances[$id])){
				$result[$id] = [
					"name" => $this->descriptions[$id]["name"],
					"version" => $this->descriptions[$id]["version"],
					"enabled" => $this->instances[$id]["enabled"]
				];
			}
		}
		return $result;
	}

	/**
	 * @return string|null
	 */
	public function getModDataFolder($modId){
		$modId = strtolower($modId);
		return isset($this->instances[$modId]) ? $this->instances[$modId]["dataFolder"] : null;
	}

	/**
	 * Disables Mods in reverse dependency order.
	 */
	public function disableAll(){
		foreach(array_reverse($this->loadOrder) as $id){
			if(!isset($this->instances[$id])){
				continue;
			}
			try{
				if($this->instances[$id]["enabled"]){
					$this->instances[$id]["instance"]->onDisable($this->server);
				}
			}catch(\Throwable $e){
				$this->server->getLogger()->critical("[ServerMods] Disable failed for " . $id . ": " . $e->getMessage());
				$this->server->getLogger()->logException($e);
			}finally{
				// Cleanup is mandatory even when onDisable() throws or a Mod failed
				// partway through onLoad()/onEnable(). Do not retain stale services.
				$this->instances[$id]["enabled"] = false;
				$this->removeOwnedServices($id);
			}
		}
		$this->enabled = false;
	}

	private function removeOwnedServices($ownerModId){
		foreach($this->serviceOwners as $serviceId => $versions){
			foreach($versions as $apiVersion => $ownerId){
				if($ownerId === $ownerModId){
					unset($this->serviceOwners[$serviceId][$apiVersion], $this->services[$serviceId][$apiVersion]);
				}
			}
			if(!isset($this->serviceOwners[$serviceId]) or count($this->serviceOwners[$serviceId]) === 0){
				unset($this->serviceOwners[$serviceId], $this->services[$serviceId]);
			}
		}
	}
}
