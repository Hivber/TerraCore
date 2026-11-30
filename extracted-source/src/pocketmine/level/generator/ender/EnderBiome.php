<?php

/*
 * End biome definition for TerraCore.
 * Based on the Ender biome implementation in MCPE-Servers by Asparanc.
 * Upstream: https://github.com/venkatarajasekhar/MCPE-Servers (GNU GPL v3).
 */

namespace pocketmine\\level\\generator\\ender;

use pocketmine\\level\\generator\\biome\\Biome;

class EnderBiome extends Biome{

	public function getName() : string{
		return "Ender";
	}

	/**
	 * Returns the biome map color.
	 * TerraCore's Biome base class requires this method.
	 *
	 * @return int
	 */
	public function getColor(){
		return 0;
	}
}
