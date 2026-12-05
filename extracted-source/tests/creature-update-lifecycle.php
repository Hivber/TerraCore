<?php

namespace pocketmine\entity{

    class Entity{
        public $baseTicks = 0;
        public $movementUpdates = 0;
        public $moves = 0;
        public $motionX = 0.1;
        public $motionY = 0.0;
        public $motionZ = 0.1;
        public $onGround = false;
        public $closed = false;
        protected $gravity = 0.08;
        protected $drag = 0.02;

        public function entityBaseTick($tickDiff = 1){
            ++$this->baseTicks;
            return true;
        }

        protected function updateMovement(){
            ++$this->movementUpdates;
        }

        public function onUpdate($tick){
            if($this->closed){
                return false;
            }
            $this->entityBaseTick(1);
            $this->updateMovement();
            return true;
        }
    }

    abstract class Living extends Entity{}
}

namespace{
    require __DIR__ . "/../src/pocketmine/entity/Creature.php";

    class CreatureUpdateFixture extends \pocketmine\entity\Creature{
        public function isAlive(){ return true; }
        public function move($x, $y, $z){ ++$this->moves; }
    }

    $creature = new CreatureUpdateFixture();
    if(!$creature->onUpdate(1)){
        throw new RuntimeException("Creature update unexpectedly returned false");
    }
    if($creature->baseTicks !== 1){
        throw new RuntimeException("Creature base tick must execute exactly once; got " . $creature->baseTicks);
    }
    if($creature->movementUpdates !== 1){
        throw new RuntimeException("Creature movement update must execute exactly once; got " . $creature->movementUpdates);
    }
    if($creature->moves !== 1){
        throw new RuntimeException("Creature physics movement must execute exactly once; got " . $creature->moves);
    }
    echo "Creature update lifecycle tests passed\n";
}
