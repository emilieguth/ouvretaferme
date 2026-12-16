<?php
namespace network;

class Person extends PersonElement {

	// Le droit et l'état d'une fiche se lisent sur son réseau, chargé avec elle.
	public static function getSelection(): array {

		return parent::getSelection() + [
			'community' => ['name', 'type', 'communityType', 'status']
		];

	}

	// La fiche est lue et écrite par l'équipe du réseau qui la tient, jamais par la personne elle-même, et seul un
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

	// Un réseau fermé ne suit plus personne, et une personne qui a quitté le réseau ne s'écrit plus.
	public function acceptWrite(): bool {

		$this->expects(['status', 'community' => ['status']]);

		return (
			$this['community']->active() and
			$this['status'] === Person::ACTIVE
		);

	}

	// L'adhésion se lit sur la fiche quand la liste l'a posée (`PersonLib::fillMember()`), une seule requête pour
	// toutes ; ses appelants exigent un réseau ouvert, l'état du réseau porté par l'adhésion n'y change donc rien.
	public function isMember(): bool {

		$this->expects(['community', 'user']);

		if($this->offsetExists('member') === FALSE) {
			PersonLib::fillMember($this['community'], new \Collection([$this]));
		}

		return $this['member']->notEmpty();

	}

	// La clé du tri par nom puis prénom, sans la casse ni les accents : celle du compte pour un membre, celle de la fiche
	// sinon, l'adresse départageant deux homonymes.
	public function getSortKey(): string {

		$this->expects(['member', 'firstName', 'lastName', 'email']);

		if($this['member']->notEmpty()) {
			return self::getMemberSortKey($this['member']);
		}

		return toFqn($this['lastName'].' '.$this['firstName'].' '.$this['email'], ' ');

	}

	// L'annuaire range les membres, lus sur leur adhésion, et les fiches des autres personnes dans une seule liste.
	public static function getMemberSortKey(\structure\Member $eMember): string {

		$eMember->expects(['user' => ['firstName', 'lastName']]);

		return toFqn($eMember['user']['lastName'].' '.$eMember['user']['firstName'], ' ');

	}

	// Un membre quitte le réseau par son adhésion (« Retirer du groupe »), que sa fiche suit : elle ne sort pas seule.
	public function acceptUpdateStatus(): bool {

		return (
			$this->acceptWrite() and
			$this->isMember() === FALSE
		);

	}

	// Une invitation s'envoie à l'adresse de la fiche, active ou partie, d'une personne qui n'est pas membre.
	public function acceptInvite(): bool {

		$this->expects(['email', 'community' => ['status']]);

		return (
			$this['community']->active() and
			$this['email'] !== NULL and
			$this->isMember() === FALSE
		);

	}

	public static function properties(\PropertyList $l): void {

		// Une adresse est celle d'une seule personne du réseau. À la création, celle d'une personne partie ne se
		// refuse pas : sa fiche revient (`PersonLib::create()`).
		$l->property('email')
			->addAfterCheck('duplicate', function(?string $email): bool {

				if($email === NULL) {
					return TRUE;
				}

				// Une fiche neuve porte un identifiant vide (`ModulePage::doCreate()`).
				$this->expects(['community', 'id']);

				return Person::model()
					->whereCommunity($this['community'])
					->whereEmail($email)
					->whereId('!=', $this['id'], if: $this['id'] !== NULL)
					->whereStatus(Person::ACTIVE, if: $this['id'] === NULL)
					->exists() === FALSE;

			});

		// Retirer du réseau est le seul changement d'état qu'une page écrit : une fiche revient par l'ajout ou
		// l'invitation de la personne.
		$l->property('status')
			->addAfterCheck('inactive', fn(?string $status): bool => ($status === Person::INACTIVE));

		// Le champ « Ferme » de la création : une ferme active du réseau, relue dans le réseau de la fiche, ou une
		// ferme neuve au seul nom saisi (`new`, nom dans `producerName`). Vide, la fiche n'a pas de ferme.
		$l->property('producer')
			->addBeforeCast('network', function(mixed $value, \PropertyList $l): bool {

				$this->expects(['community']);

				$this['eProducerLinked'] = new Producer();
				$this['eProducerNew'] = new Producer();

				if($value === NULL or $value === '') {
					return TRUE;
				}

				if($value === 'new') {

					$this['eProducerNew'] = new Producer([
						'community' => $this['community']
					]);

					// Un nom vide est refusé par la fiche de ferme elle-même (`Producer::name.check`), qui le dit.
					$this['eProducerNew']->build(['name'], ['name' => $l->input['producerName'] ?? '']);

					return TRUE;

				}

				if(
					is_string($value) === FALSE or
					ctype_digit($value) === FALSE
				) {
					return FALSE;
				}

				$this['eProducerLinked'] = ProducerLib::getActiveForCommunity($this['community'], (int)$value);

				return $this['eProducerLinked']->notEmpty();

			});

	}

}
?>
