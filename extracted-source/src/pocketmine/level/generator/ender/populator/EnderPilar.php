<?php

/*
 * End obsidian pillar populator adapted from the historical MCPE-Servers /
 * GenisysPro implementation. The MCPE-Servers version credits Asparanc.
 * Uses the chunk Random instance so generation remains deterministic.
 */

namespace pocketmine\level\generator\ender\populator;

use pocketmine\block\Block;
use pocketmine\level\ChunkManager;
use pocketmine\level\generator\populator\Populator;
use pocketmine\utils\Random;

class EnderPilar extends Populator{

	/** @var ChunkManager */
	private $level;
	private $randomAmount = 0;
	private $baseAmount = 0;

	public function setRandomAmount($amount){
		$this->randomAmount = (int) $amount;
	}

	public function setBaseAmount($amount){
		$this->baseAmount = (int) $amount;
	}

	public function populate(ChunkManager $level, $chunkX, $chunkZ, Random $random){
		if($random->nextRange(0, 100) >= 10){
			return;
		}

		$this->level = $level;
		$amount = $random->nextRange(0, $this->randomAmount + 1) + $this->baseAmount;
		for($i = 0; $i < $amount; ++$i){
			$x = $random->nextRange($chunkX * 16, $chunkX * 16 + 15);
			$z = $random->nextRange($chunkZ * 16, $chunkZ * 16 + 15);
			$y = $this->getHighestWorkableBlock($x, $z);
			if($y < 0 || $this->level->getBlockIdAt($x, $y, $z) !== Block::END_STONE){
				continue;
			}

			$height = $random->nextRange(28, 50);
			for($ny = $y; $ny < $y + $height && $ny < 128; ++$ny){
				for($r = 0.5; $r < 5; $r += 0.5){
					$step = 360 / (2 * pi() * $r);
					for($d = 0; $d < 360; $d += $step){
						$px = (int) round($x + cos(deg2rad($d)) * $r);
						$pz = (int) round($z + sin(deg2rad($d)) * $r);
						$level->setBlockIdAt($px, $ny, $pz, Block::OBSIDIAN);
					}
				}
			}
		}
	}

	private function getHighestWorkableBlock($x, $z){
		for($y = 127; $y >= 0; --$y){
			if($this->level->getBlockIdAt($x, $y, $z) === Block::END_STONE){
				return $y;
			}
		}
		return -1;
	}
}
