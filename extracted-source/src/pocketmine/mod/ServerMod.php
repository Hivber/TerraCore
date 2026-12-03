<?php

/*
 * TerraCore Server Mod API
 * Server-side Mods are trusted code running inside the server process.
 * Target runtime: PHP 7.2.8.
 */

namespace pocketmine\mod;

use pocketmine\Server;

/**
 * Lifecycle contract for a TerraCore server Mod.
 *
 * Mods execute with server-process privileges. They are not sandboxed.
 */
interface ServerMod{

	/**
	 * Called after dependencies have been loaded, before any Mod is enabled.
	 *
	 * @param Server $server
	 * @return void
	 */
	public function onLoad(Server $server);

	/**
	 * Called after all discovered Mods have completed onLoad().
	 *
	 * @param Server $server
	 * @return void
	 */
	public function onEnable(Server $server);

	/**
	 * Called in reverse dependency order during shutdown.
	 *
	 * @param Server $server
	 * @return void
	 */
	public function onDisable(Server $server);
}
