<?php
namespace payment;

class Method extends MethodElement {

	public function canRead(): bool {

		$this->expects(['structure']);

		return (
			$this['structure']->empty() === FALSE and
			$this['structure']->canWrite()
		);

	}

	/**
	 * Écrire un mode de règlement est un réglage de la structure, réservé à qui la gère (décidé le 2026-11-17).
	 */
	public function canWrite(): bool {

		$this->expects(['structure']);

		return (
			$this['structure']->notEmpty() and
			$this['structure']->canManage()
		);

	}

	public function canUse(): bool {

		return (
			($this['structure']->empty() or $this['structure']->canWrite())
			and $this['status'] === Method::ACTIVE
		);

	}

	public function acceptPurchase(): bool {

		$this->expects(['fqn', 'status']);

		return (
			$this['status'] !== Method::DELETED and
			in_array($this['fqn'], MethodLib::PURCHASE, TRUE)
		);

	}

	public function acceptRestrictions(): bool {
		return in_array($this['fqn'], [MethodLib::ONLINE_CARD, MethodLib::TRANSFER]);
	}

	/**
	 * La cagnotte est réservée aux particuliers pour toutes les structures (décidé le 2026-10-31) : son type de client ne se
	 * modifie pas.
	 */
	public function acceptCustomerTypeUpdate(): bool {
		return ($this['fqn'] !== MethodLib::WALLET);
	}

	/**
	 * Un mode encaissé par un prestataire ne s'active ni ne se désactive à la main : le désactiver ne coupait pas
	 * l'encaissement, et relier le compte l'active. Le mode par SumUp fait exception tant qu'aucun compte n'est relié :
	 * des structures y notent des règlements sans compte, et après le retrait du compte il reste proposé à la caisse
	 * et dans les ventes, où seul son interrupteur le coupe (décidé le 2026-11-30).
	 */
	public function acceptStatusUpdate(): bool {

		$this->expects(['fqn', 'structure']);

		if(in_array($this['fqn'], MethodLib::PARTNER_CARDS, TRUE) === FALSE) {
			return TRUE;
		}

		return (
			$this['fqn'] === MethodLib::SUMUP_CARD and
			PartnerLib::isLinked($this['structure'], Link::SUMUP) === FALSE
		);

	}

	/**
	 * Une méthode de paiement n'accepte d'être écrite que si sa ferme l'accepte.
	 *
	 * ⚠️ Sans elle, `canRead()` rend `structure->canWrite()` — que la ferme école ouvre — et
	 * `canCreate()` y retombe faute de `canWrite()` propre : n'importe quel compte connecté
	 * créait une méthode de paiement sur la ferme école. Mesuré le 2026-09-05.
	 *
	 * En `accept*` et non en `can*` : `ModuleApi` n'appelle que les `accept*`
	 * (`framework/core/Api.php:446`, `572`, `640`). Même forme que `selling\Sale::acceptWrite()`.
	 */
	public function acceptWrite(): bool {

		$this->expects(['structure']);

		return ($this['structure']->empty() or $this['structure']->acceptWrite());

	}

	/**
	 * ⚠️ `acceptWrite()` rappelé : `acceptDelete()` étant redéfini, il ne retombe plus dessus.
	 */
	public function acceptDelete(): bool {

		return (
			$this->acceptWrite() and
			$this['fqn'] === NULL
		);

	}

	public function acceptCustomer(\selling\Customer $eCustomer): bool {

		if($this['fqn'] === \payment\MethodLib::WALLET) {
			return $eCustomer->acceptWallet();
		} else {
			return TRUE;
		}

	}

	/**
	 * Une vente sans client compte pour un particulier : c'est le cas de la caisse, où l'on ne sait
	 * pas à qui l'on vend.
	 */
	public function acceptCustomerType(\selling\Customer $eCustomer): bool {

		$this->expects(['customerType']);

		if($this['customerType'] === Method::ALL) {
			return TRUE;
		}

		if($eCustomer->empty()) {
			return ($this['customerType'] === Method::PRIVATE);
		}

		return match($this['customerType']) {
			Method::PRIVATE => $eCustomer->isPrivate(),
			Method::PRO => $eCustomer->isPro()
		};

	}

	public function acceptManualUpdate(): bool {

		if($this->empty()) {
			return TRUE;
		}

		$this->expects(['status', 'fqn']);

		return (
			$this['status'] === Method::ACTIVE and
			$this['fqn'] !== \payment\MethodLib::ONLINE_CARD
		);

	}

	/** Une carte bancaire : le mode « Carte bancaire », Stripe, SumUp, ou un mode créé avec son prestataire. */
	public function isCard(): bool {

		$this->expects(['fqn', 'cardProvider']);

		return (
			in_array($this['fqn'], MethodLib::CARDS, TRUE) or
			$this['cardProvider'] !== NULL
		);

	}

	public function isOnline(): bool {

		$this->expects(['online']);

		return $this['online'] === TRUE;

	}

	public static function properties(\PropertyList $l): void {

		$l->property('status')
			->addAfterCheck('deleted', function(string $status) {

				// Un mode se supprime une fois créé, et seulement s'il est créé par la structure
				return (
					$status !== Method::DELETED or
					(
						$this['fqn'] === NULL and
						$this->exists()
					)
				);

			})
			->addAfterCheck('wallet', function(string $status)  {

				if(
					$this['fqn'] === MethodLib::WALLET and
					$status === Method::INACTIVE
				) {

					return \selling\Customer::model()
						->whereStructure($this['structure'])
						->whereWallet('!=', NULL)
						->exists() === FALSE;

				}

				return TRUE;

			});

		// Un mode carte le reste : seul son prestataire change, d'un prestataire à un autre (décidé le 2026-12-08)
		$l->property('cardProvider')
			->replaceCheck(fn(?string $cardProvider) => in_array($cardProvider, MethodLib::PROVIDERS, TRUE))
			// Le nom se fait du prestataire : un second mode du même prestataire en serait le doublon. Revu sous verrou à
			// l'écriture (`MethodLib::create()`, `update()`)
			// Un autre prestataire se juge par le nom qu'on lui donne (`cardProviderOther.duplicate`)
			->addAfterCheck('duplicate', fn(string $cardProvider) => (
				$cardProvider === Method::OTHER or
				in_array($cardProvider, MethodLib::getCardKeys($this['structure'], $this), TRUE) === FALSE
			));

		// Le nom n'appartient qu'à un autre prestataire : il se vide dès que la carte en change
		$l->property('cardProviderOther')
			->addAfterCast('provider', function(?string &$cardProviderOther): bool {

				if($this['cardProvider'] !== Method::OTHER) {
					$cardProviderOther = NULL;
				}

				return TRUE;

			})
			// La carte sans prestataire nommé est le cahier « Carte bancaire » fourni par défaut (décidé le 2026-12-09)
			->required(fn(\PropertyList $l): bool => ($this['cardProvider'] === Method::OTHER))
			->addAfterCheck('reserved', fn(?string $cardProviderOther) => (
				$cardProviderOther === NULL or
				MethodLib::isCardProviderOtherReserved($cardProviderOther) === FALSE
			))
			->addAfterCheck('duplicate', fn(?string $cardProviderOther) => (
				$this['cardProvider'] !== Method::OTHER or
				in_array(MethodLib::getCardKey(Method::OTHER, $cardProviderOther), MethodLib::getCardKeys($this['structure'], $this), TRUE) === FALSE
			));

		// Montré tel quel au client qui règle par Wero : la même forme que le téléphone d'un client ou de la structure
		$l->property('phone')
			->addAfterCheck('format', function(?string $phone): bool {

				return (
					$phone === NULL or
					preg_match('/^[0-9 \+]+$/si', $phone) > 0
				);

			})
			// Le client compose le numéro tel qu'il est écrit : dix chiffres d'un numéro français, ou le + d'un numéro
			// international suivi de 8 à 15 chiffres (E.164). La chaîne s'arrête au premier refus, donc ici les caractères
			// sont déjà ceux de l'étape format
			->addAfterCheck('number', fn(?string $phone): bool => (
				$phone === NULL or
				preg_match('/^(0[0-9]{9}|\+[0-9]{8,15})$/', str_replace(' ', '', $phone)) === 1
			));

		$l->property('limitCustomers')
			->addAfterCast('collection', fn(mixed &$customers) => \selling\CustomerLib::buildCollection($this, $customers, FALSE));

		$l->property('excludeCustomers')
			->addAfterCast('collection', fn(mixed &$customers) => \selling\CustomerLib::buildCollection($this, $customers, FALSE))
			->addAfterCheck('consistency', function($customers): bool {

				if(
					($this['limitCustomers'] === [] and $this['limitGroups'] === [] and $this['excludeGroups'] === [] and $customers === []) or
					($this['limitCustomers'] or $this['limitGroups']) xor ($this['excludeGroups'] or $customers)
				) {
					return TRUE;
				} else {
					return FALSE;
				}

			});

		$l->property('limitGroups')
			->addAfterCast('collection', fn(mixed &$groups) => \selling\CustomerGroupLib::buildCollection($this, $groups, FALSE));

		$l->property('excludeGroups')
			->addAfterCast('collection', fn(mixed &$groups) => \selling\CustomerGroupLib::buildCollection($this, $groups, FALSE));

	}
}
?>
