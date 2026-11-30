<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \\ ___   ___| | _____| |_|  \\/  (_)_ __   ___      |  \\/  |  _ \\
 * | |_) / _ \\ / __| |/ / _ \\ __| |\\/| | | '_ \\ / _ \\_____| |\\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | | |  __/_____| |  | |  __/
 * |_|   \\___/ \\___|_|\\_\\___|\\__|_|  |_|_|_| |_|\\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 */

namespace pocketmine\\command\\defaults;

use pocketmine\\command\\CommandSender;
use pocketmine\\level\\Position;
use pocketmine\\utils\\TextFormat;

class WorldCommand extends VanillaCommand{

    public function __construct($name){
        parent::__construct(
            $name,
            "Teleport a player to a loaded world",
            "/world <玩家名称> <目标世界名称>"
        );
        $this->setPermission("pocketmine.command.teleport");
    }

    public function execute(CommandSender $sender, $currentAlias, array $args){
        if(!$this->testPermission($sender)){
            return true;
        }

        if(count($args) !== 2){
            $sender->sendMessage(TextFormat::RED . "用法: /world <玩家名称> <目标世界名称>");
            return true;
        }

        $target = $sender->getServer()->getPlayer($args[0]);
        if($target === null or !$target->isOnline()){
            $sender->sendMessage(TextFormat::RED . "找不到在线玩家: " . $args[0]);
            return true;
        }

        $level = $sender->getServer()->getLevelByName($args[1]);
        if($level === null){
            $worlds = [];
            foreach($sender->getServer()->getLevels() as $loadedLevel){
                $worlds[] = $loadedLevel->getFolderName();
            }
            $sender->sendMessage(TextFormat::RED . "目标世界未加载或不存在: " . $args[1]);
            $sender->sendMessage(TextFormat::YELLOW . "已加载世界: " . implode(", ", $worlds));
            return true;
        }

        $spawn = $level->getSafeSpawn();
        if(!($spawn instanceof Position)){
            $sender->sendMessage(TextFormat::RED . "无法获取目标世界的安全出生位置: " . $args[1]);
            return true;
        }

        if(!$target->teleport($spawn)){
            $sender->sendMessage(TextFormat::RED . "传送失败: " . $target->getName());
            return true;
        }

        $message = TextFormat::GREEN . "已将玩家 " . $target->getName() . " 传送至世界 " . $level->getFolderName() . "。";
        $sender->sendMessage($message);
        if($target !== $sender){
            $target->sendMessage(TextFormat::GREEN . "你已被传送至世界 " . $level->getFolderName() . "。");
        }

        return true;
    }
}
