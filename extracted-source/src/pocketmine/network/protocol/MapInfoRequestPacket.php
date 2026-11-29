<?php

/*
 *  ______   _____    ______  __   __  ______
 * /  ___/  /  ___|  / ___  \ \ \ / / |  ____|
 * | |___  | |      | |___| |  \ / /  | |____
 * \___  \ | |      |  ___  |   / /   |  ____|
 *  ___| | | |____  | |   | |  / / \  | |____
 * /_____/  \_____| |_|   |_| /_/ \_\ |______|
 * 生存斧服务器Minecraft PE 0.14.x核心.
 * By Sunch233#3226 QQ2125696621 And KKK
 * @link https://github.com/ScaxeTeam/Scaxe/
 * Copy From WallBanner
*/

namespace pocketmine\network\protocol;

class MapInfoRequestPacket extends DataPacket {

	const NETWORK_ID = Info::MAP_INFO_REQUEST_PACKET;

	/** @var int */
	public $mapId;

	public function decode() {
		$this->mapId = $this->getLong();
	}

	public function encode(){
		$this->reset();
		$this->putLong($this->mapId);
	}

}