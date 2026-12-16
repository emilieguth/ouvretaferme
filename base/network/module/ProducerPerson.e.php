<?php
namespace network;

class ProducerPerson extends ProducerPersonElement {

	// Le droit et l'état d'une fiche se lisent sur son réseau, chargé avec elle.
	public static function getSelection(): array {

		return parent::getSelection() + [
			'person' => ['status', 'community' => ['name', 'type', 'communityType', 'status']]
		];

	}

	// Le lien suit la fiche de la personne, dont le réseau est celui de la ferme.
	public function canRead(): bool {

		$this->expects(['person' => ['community' => ['type', 'communityType']]]);

		return $this['person']->canRead();

	}

	// Une ferme se lie à une personne active du réseau qui la tient.
	public function acceptCreate(): bool {

		$this->expects(['person' => ['status', 'community' => ['status']]]);

		return $this['person']->acceptWrite();

	}

	public static function properties(\PropertyList $l): void {

		// Une ferme active du même réseau que la personne, qui ne lui est pas déjà liée.
		$l->property('producer')
			->addAfterCheck('community', function(Producer $eProducer): bool {

				$this->expects(['person' => ['community']]);

				return Producer::model()
					->whereId($eProducer)
					->whereCommunity($this['person']['community'])
					->whereStatus(Producer::ACTIVE)
					->exists();

			})
			->addAfterCheck('duplicate', function(Producer $eProducer): bool {

				return ProducerPerson::model()
					->wherePerson($this['person'])
					->whereProducer($eProducer)
					->exists() === FALSE;

			});

	}

}
?>
