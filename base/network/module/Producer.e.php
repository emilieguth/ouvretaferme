<?php
namespace network;

class Producer extends ProducerElement {

	// Le droit et l'état d'une fiche se lisent sur son réseau, chargé avec elle.
	public static function getSelection(): array {

		return parent::getSelection() + [
			'community' => ['name', 'type', 'communityType', 'status']
		];

	}

	// La fiche est lue et écrite par l'équipe du réseau qui la tient, jamais par la ferme elle-même, et seul un
	// réseau en tient : l'équipe d'une ferme ne lit pas une fiche posée sous sa structure.
	public function canRead(): bool {

		$this->expects(['community' => ['type', 'communityType']]);

		return (
			$this['community']->isNetwork() and
			$this['community']->getMember()->isStaff()
		);

	}

	// Héritage coupé : une fiche neuve n'a pas encore d'état, seul celui du réseau compte.
	public function acceptCreate(): bool {

		$this->expects(['community' => ['status']]);

		return $this['community']->active();

	}

	// Un réseau fermé ne suit plus aucune ferme, et une ferme qui a quitté le réseau ne s'écrit plus.
	public function acceptWrite(): bool {

		$this->expects(['status', 'community' => ['status']]);

		return (
			$this['community']->active() and
			$this['status'] === Producer::ACTIVE
		);

	}

	// Une ferme rattachée au réseau par un rattachement qui vaut encore se nomme sur Ouvretaferme : l'équipe du réseau
	// ne l'écrit pas, et elle ne sort du réseau qu'en se détachant.
	public function isLinked(): bool {

		$this->expects(['community', 'structureProducer']);

		if($this->offsetExists('linked') === FALSE) {
			ProducerLib::fillLinked($this['community'], new \Collection([$this]));
		}

		return $this['linked'];

	}

	public function acceptUpdate(): bool {

		return (
			$this->acceptWrite() and
			$this->isLinked() === FALSE
		);

	}

	public function acceptUpdateStatus(): bool {

		return $this->acceptUpdate();

	}

	// « Choisir » une ancienne ferme au formulaire d'une ferme neuve la fait revenir (`ProducerLib::restore()`).
	public function acceptRestore(): bool {

		$this->expects(['status', 'community' => ['status']]);

		return (
			$this['community']->active() and
			$this['status'] === Producer::INACTIVE
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('status')
			->addAfterCheck('inactive', fn(?string $status): bool => ($status === Producer::INACTIVE));

	}

}
?>
