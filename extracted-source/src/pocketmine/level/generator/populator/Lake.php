<?php

namespace pocketmine\level\generator\populator;

use pocketmine\block\Block;
use pocketmine\level\ChunkManager;
use pocketmine\level\generator\biome\Biome;
use pocketmine\utils\Random;

/**
 * Small, contained surface lakes for GrassMC terrain.
 * The feature stays inside its source chunk to avoid cross-chunk write races.
 */
class Lake extends Populator{

	public function populate(ChunkManager $level, $chunkX, $chunkZ, Random $random){
		if($random->nextBoundedInt(16) !== 0){
			return;
		}

		$baseX = $chunkX << 4;
		$baseZ = $chunkZ << 4;
		$centerX = $baseX + $random->nextRange(5, 10);
		$centerZ = $baseZ + $random->nextRange(5, 10);
		$radiusX = $random->nextRange(3, 5);
		$radiusZ = $random->nextRange(3, 5);

		$centerY = $this->getSurfaceY($level, $centerX, $centerZ);
		if($centerY < 60 or $centerY > 96){
			return;
		}

		$chunk = $level->getChunk($chunkX, $chunkZ);
		$localX = $centerX - $baseX;
		$localZ = $centerZ - $baseZ;
		$biomeId = $chunk->getBiomeId($localX, $localZ);
		if($biomeId === Biome::OCEAN or $biomeId === Biome::RIVER or $biomeId === Biome::DESERT or $biomeId === Biome::SWAMP){
			return;
		}

		$waterY = $centerY - 1;
		for($dx = -$radiusX; $dx <= $radiusX; ++$dx){
			for($dz = -$radiusZ; $dz <= $radiusZ; ++$dz){
				$distance = ($dx * $dx) / ($radiusX * $radiusX) + ($dz * $dz) / ($radiusZ * $radiusZ);
				if($distance > 1.0){
					continue;
				}

				$x = $centerX + $dx;
				$z = $centerZ + $dz;
				$surfaceY = $this->getSurfaceY($level, $x, $z);
				if($surfaceY < $waterY or $surfaceY > $centerY + 3){
					continue;
				}

				$floorY = max(2, $centerY - 3 - (int) round((1.0 - $distance) * 1.5));
				for($y = $floorY + 1; $y <= $surfaceY; ++$y){
					$level->setBlockIdAt($x, $y, $z, $y <= $waterY ? Block::STILL_WATER : Block::AIR);
				}

				$floorBlock = $distance > 0.58 ? Block::SAND : Block::DIRT;
				$level->setBlockIdAt($x, $floorY, $z, $floorBlock);
			}
		}
	}

	private function getSurfaceY(ChunkManager $level, $x, $z){
		for($y = 126; $y > 1; --$y){
			$id = $level->getBlockIdAt($x, $y, $z);
			if($id !== Block::AIR and $id !== Block::LEAVES and $id !== Block::LEAVES2 and $id !== Block::SNOW_LAYER and $id !== Block::STILL_WATER){
				return $y;
			}
		}
		return -1;
	}
}
