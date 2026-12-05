<?php

/*
 * Data-driven, chunk-bounded vanilla structure templates for TerraCore.
 */

namespace pocketmine\level\generator\structure;

use pocketmine\level\format\FullChunk;

class StructureTemplate{

    /** @var int */
    private $sizeX;
    /** @var int */
    private $sizeY;
    /** @var int */
    private $sizeZ;
    /** @var array */
    private $blocks = [];

    /**
     * @param int $sizeX
     * @param int $sizeY
     * @param int $sizeZ
     * @param array $blocks Entries are [x, y, z, blockId, meta].
     */
    public function __construct($sizeX, $sizeY, $sizeZ, array $blocks){
        $this->sizeX = (int) $sizeX;
        $this->sizeY = (int) $sizeY;
        $this->sizeZ = (int) $sizeZ;

        if($this->sizeX < 1 or $this->sizeX > 16
            or $this->sizeY < 1 or $this->sizeY > 32
            or $this->sizeZ < 1 or $this->sizeZ > 16){
            throw new \InvalidArgumentException("Invalid structure template dimensions");
        }

        $occupied = [];
        foreach($blocks as $block){
            if(!is_array($block) or count($block) !== 5){
                throw new \InvalidArgumentException("Invalid structure block entry");
            }

            $x = (int) $block[0];
            $y = (int) $block[1];
            $z = (int) $block[2];
            $id = (int) $block[3];
            $meta = (int) $block[4];

            if($x < 0 or $x >= $this->sizeX
                or $y < 0 or $y >= $this->sizeY
                or $z < 0 or $z >= $this->sizeZ
                or $id <= 0 or $id > 255
                or $meta < 0 or $meta > 15){
                throw new \InvalidArgumentException("Structure block is outside the template or block format");
            }

            $key = $x . ":" . $y . ":" . $z;
            if(isset($occupied[$key])){
                throw new \InvalidArgumentException("Duplicate structure template coordinate");
            }

            $occupied[$key] = true;
            $this->blocks[] = [$x, $y, $z, $id, $meta];
        }

        if(count($this->blocks) === 0){
            throw new \InvalidArgumentException("Structure template cannot be empty");
        }
    }

    /**
     * Rotates template-local X/Z coordinates clockwise.
     *
     * @return int[]
     */
    public static function transformPosition($x, $z, $sizeX, $sizeZ, $rotation) : array{
        $x = (int) $x;
        $z = (int) $z;
        $sizeX = (int) $sizeX;
        $sizeZ = (int) $sizeZ;
        $rotation = ((int) $rotation % 4 + 4) % 4;

        switch($rotation){
            case 1:
                return [$sizeZ - 1 - $z, $x];
            case 2:
                return [$sizeX - 1 - $x, $sizeZ - 1 - $z];
            case 3:
                return [$z, $sizeX - 1 - $x];
            default:
                return [$x, $z];
        }
    }

    /**
     * Places the template only when the entire rotated footprint belongs to
     * the supplied chunk and stays inside the valid legacy world height.
     * All placements are validated before the first block is written.
     */
    public function place(FullChunk $chunk, $chunkX, $chunkZ, $originX, $originY, $originZ, $rotation = 0) : bool{
        $rotation = ((int) $rotation % 4 + 4) % 4;
        $chunkBaseX = ((int) $chunkX) << 4;
        $chunkBaseZ = ((int) $chunkZ) << 4;
        $originX = (int) $originX;
        $originY = (int) $originY;
        $originZ = (int) $originZ;

        $placements = [];
        foreach($this->blocks as $block){
            $rotated = self::transformPosition($block[0], $block[2], $this->sizeX, $this->sizeZ, $rotation);
            $worldX = $originX + $rotated[0];
            $worldY = $originY + $block[1];
            $worldZ = $originZ + $rotated[1];
            $localX = $worldX - $chunkBaseX;
            $localZ = $worldZ - $chunkBaseZ;

            if($localX < 0 or $localX > 15 or $localZ < 0 or $localZ > 15
                or $worldY < 1 or $worldY > 126){
                return false;
            }

            $placements[] = [$localX, $worldY, $localZ, $block[3], $block[4]];
        }

        foreach($placements as $placement){
            $chunk->setBlock(
                $placement[0],
                $placement[1],
                $placement[2],
                $placement[3],
                $placement[4]
            );
        }

        return true;
    }

    public function getSizeX() : int{
        return $this->sizeX;
    }

    public function getSizeY() : int{
        return $this->sizeY;
    }

    public function getSizeZ() : int{
        return $this->sizeZ;
    }

    public function getBlockCount() : int{
        return count($this->blocks);
    }
}
