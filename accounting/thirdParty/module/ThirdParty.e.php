<?php
namespace thirdParty;

class ThirdParty extends ThirdPartyElement {

	const ACCOUNT_NUMBER_PREFIXES = [
		'supplierAccountNumber' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS,
		'customerAccountNumber' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
	];

	/** Les bornes de la partie saisie du numéro de compte, après son préfixe, lues sur le schéma. */
	public static function getAccountNumberSuffixRange(string $property): array {

		[$min, $max] = ThirdParty::model()->getPropertyRange($property);
		$length = mb_strlen(self::ACCOUNT_NUMBER_PREFIXES[$property]);

		return [$min - $length, $max - $length];

	}

	public static function getSelection(): array {

		return parent::getSelection() + [
			'country' => ['id', 'name', 'code'],
			'user' => ['firstName', 'lastName'],
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function getName(): ?string {

		if($this->empty()) {
			return s("Anonyme");
		} else {
			return $this['name'];
		}

	}

	/**
	 * Le nom sous lequel ce tiers figure sur une facture : sa raison sociale s'il en a une, son nom
	 * d'usage sinon.
	 *
	 * Distinct de getName(), qui reste le nom d'usage partout ailleurs dans le produit : 414 tiers du
	 * parc de dev portent une raison sociale différente de leur nom, et les confondre changerait ce
	 * qu'affichent le livre journal, le rapprochement bancaire et les PDF.
	 */
	public function getInvoiceName(): string {

		if($this->empty()) {
			return '';
		}

		return (string)($this['legalName'] ?? $this['name'] ?? '');

	}

	public function getSupplierAccountLabel(): string {

		if($this->notEmpty() and $this['supplierAccountNumber'] !== NULL) {
			return $this['supplierAccountNumber'];
		}

		return \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS);

	}

	/**
	 * Le SIREN du tiers, dérivé du SIRET quand la colonne dédiée est vide : les deux sources coexistent
	 * selon la voie d'arrivée, le flux PDP remplissant `siren` et la saisie `siret`.
	 */
	public function getSiren(): ?string {

		if($this->empty()) {
			return NULL;
		}

		if($this['siren'] !== NULL) {
			return $this['siren'];
		}

		return $this['siret'] === NULL ? NULL : mb_substr($this['siret'], 0, 9);

	}

	public function acceptAddAddress(): bool {
		return ($this['country']->notEmpty() and $this['siren'] !== NULL);
	}

	/** La roue de l'onglet Factures d'achat de la déclaration de TVA pose la marque et ne la retire pas : le retrait, qui fige des factures, passe par la fiche (ThirdPartyLib::update()). */
	public function acceptMarkSupplierVatOnPayment(): bool {

		$this->expects(['hasSupplierVatOnPayment']);

		return ($this['hasSupplierVatOnPayment'] === FALSE);

	}

	public function acceptDelete(): bool {

		$this->expects(['electronicAddresses']);
		$eStructure = \structure\Structure::getConnected();

		if(\company\CompanySetting::isInvoicingActive($eStructure) and empty($this['electronicAddresses']) === FALSE) {

			$addresses = $this['electronicAddresses'];

			if(AddressLib::areAdressesUsed($addresses)) {
				return FALSE;
			}

		}

		$hasAccounting = $eStructure->conf(\structure\Feature::class)['hasAccounting'];

		return (
			$this->exists() === TRUE and
			($hasAccounting === FALSE or \journal\Operation::model()->whereThirdParty($this)->count() === 0) and
			($hasAccounting === FALSE or \account\Account::model()->whereThirdParty($this)->count() === 0) and
			// Un tiers pour qui une déclaration des honoraires compte une écriture sans tiers ne disparaît pas sous elle
			($hasAccounting === FALSE or \fees\Assignment::model()->whereThirdParty($this)->count() === 0) and
			// Une ligne de cahier de caisse le nomme, et l'import le poserait sur ses écritures
			($hasAccounting === FALSE or \cash\Cash::model()->whereThirdParty($this)->count() === 0) and
			\selling\Customer::model()->whereStructure($eStructure)->whereThirdParty($this)->count() === 0
		);

	}

	public static function normalizeSiret(?string $siret): ?string {

		if($siret === NULL) {
			return NULL;
		}

		return preg_replace('/[\s\p{Zs}]+/u', '', $siret);

	}

	/**
	 * Les classes du plan qui s'écrivent au journal sous ce libellé de 8, complétées par des 0 : 41180000
	 * pour 4118, 41180, 411800, 4118000 et 41180000.
	 */
	public static function getClassesCompletedTo(string $accountLabel): array {

		$classes = [$accountLabel];

		for($length = mb_strlen(rtrim($accountLabel, '0')); $length < mb_strlen($accountLabel); $length++) {
			$classes[] = mb_substr($accountLabel, 0, $length);
		}

		return $classes;

	}

	public static function properties(\PropertyList $l): void {

		// Le nom du tiers est le libellé de son numéro dans le FEC (`FecLib::getThirdPartyAccountNames()`)
		$l->property('name')
			->addAfterCheck('fec', function(?string $name): bool {

				return $name === NULL or \financialYear\FecLib::acceptLabel($name);

			})
			->addAfterCheck('duplicate', function(?string $name): bool {

				return (ThirdParty::model()
					->whereId('!=', fn() => $this['id'], if: $this->exists())
					->whereName($name)
					->exists() === FALSE);

			});

		$l->property('legalName')
			->addAfterCheck('duplicate', function(?string $legalName): bool {

				if($legalName === NULL) {
					return TRUE;
				}

				return (ThirdParty::model()
					->whereLegalName($legalName)
					->whereId('!=', fn() => $this['id'], if: $this->exists())
					->exists() === FALSE);

			});

		// La fiche n'offre que les deux valeurs de la nature, et une nature posée n'est jamais retirée. L'annuaire et la
		// reprise écrivent sans build(), et ne posent la nature que d'un tiers qui n'en a pas
		$l->property('type')
			->addAfterCheck('empty', fn(?string $type): bool => $type !== NULL);

		// Une personne morale n'a ni nom de famille ni prénoms : ThirdPartyLib::update() les efface quand la nature
		// change, et ils ne s'écrivent que sur une personne physique
		foreach(['lastName', 'firstNames'] as $property) {

			$l->property($property)
				->addAfterCheck('natural', function(?string $value): bool {

					$this->expects(['type']);

					return ($value === NULL or $this['type'] === ThirdParty::NATURAL);

				});

		}

		$l->property('siret')
			->addAfterCast('spaces', function(?string &$siret): bool {

				$siret = self::normalizeSiret($siret);

				return TRUE;

			})
			->addAfterCheck('duplicate', function(?string $siret): bool {

				if($siret === NULL) {
					return TRUE;
				}

				return (ThirdParty::model()
					->whereSiret($siret)
					->whereId('!=', fn() => $this['id'], if: $this->exists())
					->exists() === FALSE);

			});

		// Le membre relié se choisit dans l'équipe que propose le formulaire, et un membre ne se relie
		// qu'à un seul tiers : c'est par ce tiers que se trouve le compte courant de l'associé.
		$l->property('user')
			->addAfterCheck('member', function(\user\User $eUser): bool {

				return (
					$eUser->empty() or
					\structure\MemberLib::getUsersActiveByStructure(\structure\Structure::getConnected())->offsetExists($eUser['id'])
				);

			})
			->addAfterCheck('duplicate', function(\user\User $eUser): bool {

				if($eUser->empty()) {
					return TRUE;
				}

				return (ThirdParty::model()
					->whereUser($eUser)
					->whereId('!=', fn() => $this['id'], if: $this->exists())
					->exists() === FALSE);

			});

		// La roue de l'onglet Factures d'achat de la TVA (`for: 'mark'`) ne fait que poser la marque. Son retrait fige des factures
		// après une confirmation que seule la fiche demande, et acceptMarkSupplierVatOnPayment() lit la marque hors du verrou
		// que ThirdPartyLib::update() pose : une autre valeur postée sur cette route se refuse donc avant l'écriture.
		$l->property('hasSupplierVatOnPayment')
			->addAfterCheck('marked', function(?bool $hasSupplierVatOnPayment, \PropertyList $l): bool {
				return ($l->for !== 'mark' or $hasSupplierVatOnPayment === TRUE);
			});

		foreach(self::ACCOUNT_NUMBER_PREFIXES as $property => $prefix) {

			[$min, $max] = ThirdParty::model()->getPropertyRange($property);
			[$suffixMin, $suffixMax] = self::getAccountNumberSuffixRange($property);

			// Les collisions ne se contrôlent que sur un numéro qui change (décidé le 2026-11-08) : une fiche
			// déjà en collision reste modifiable tant qu'on ne touche pas à son numéro.
			$isKept = fn(ThirdParty $eThirdParty, string $accountNumber): bool => (
				$eThirdParty->exists() and
				ThirdParty::model()->whereId($eThirdParty['id'])->where($property, $accountNumber)->exists()
			);

			$l->property($property)
				->addAfterCast('prefix', function(?string &$accountNumber) use($prefix): bool {

					if($accountNumber === NULL or $accountNumber === '') {
						$accountNumber = NULL;
					} else {
						$accountNumber = $prefix.mb_strtoupper($accountNumber);
					}

					return TRUE;

				})
				// La taille se juge avant le reste, chacune avec son message : le schéma n'en a qu'un pour les deux
				->addAfterCast('tooShort', fn(?string $accountNumber): bool => ($accountNumber === NULL or mb_strlen($accountNumber) >= $min))
				->addAfterCast('tooLong', fn(?string $accountNumber): bool => ($accountNumber === NULL or mb_strlen($accountNumber) <= $max))
				->addAfterCheck('format', function(?string $accountNumber) use($prefix, $suffixMin, $suffixMax): bool {

					return ($accountNumber === NULL or preg_match('/^'.$prefix.'[A-Z0-9]{'.$suffixMin.','.$suffixMax.'}$/', $accountNumber) === 1);

				})
				// Un compte du plan s'écrit au journal complété par des 0 jusqu'à 8 : 4118 y devient 41180000, et
				// prend le numéro du tiers dont le suffixe est 8.
				->addAfterCheck('taken', function(?string $accountNumber) use($isKept): bool {

					if($accountNumber === NULL or $isKept($this, $accountNumber)) {
						return TRUE;
					}

					return (
						ThirdPartyLib::isAccountNumberTaken($accountNumber, $this) === FALSE and (
							mb_strlen($accountNumber) > \account\AccountLabelLib::ACCOUNT_LABEL_SIZE or
							\account\Account::model()->whereClass('IN', self::getClassesCompletedTo($accountNumber))->exists() === FALSE
						)
					);

				})
				// La balance et le grand livre regroupent les comptes par leur début : un numéro qui en commence
				// un autre, ou qu'un autre commence, mêlerait les deux. Un compte du plan s'écrit au journal sur
				// 8 caractères, et se confond avec le début d'un numéro plus long qui commence par ce libellé.
				->addAfterCheck('extends', function(?string $accountNumber) use($isKept): bool {

					return (
						$accountNumber === NULL or $isKept($this, $accountNumber) or (
							ThirdPartyLib::isAccountNumberOverlapping($accountNumber, $this) === FALSE and (
								mb_strlen($accountNumber) <= \account\AccountLabelLib::ACCOUNT_LABEL_SIZE or
								\account\Account::model()->whereClass('IN', self::getClassesCompletedTo(mb_substr($accountNumber, 0, \account\AccountLabelLib::ACCOUNT_LABEL_SIZE)))->exists() === FALSE
							)
						)
					);

				});

		}

	}

}
?>
