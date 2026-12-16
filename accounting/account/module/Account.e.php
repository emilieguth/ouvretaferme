<?php
namespace account;

class Account extends AccountElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'name' => new \Sql('CONCAT(class, ". ", description)'),
			'journalCode' => ['id', 'color', 'name'],
			'vatAccount?' => fn($e) => Account::delegate($e, 'vatClass'),
			'financialYear' => \financialYear\FinancialYearElement::getSelection(),
			'thirdParty' => \thirdParty\ThirdPartyElement::getSelection(),
		];

	}

	public static function delegate(\Element $e, string $parentProperty): \Closure {

		return fn() => new \account\Account(['class' => $e[$parentProperty]]);

	}

	public static function isAncillaryOpen(): bool {

		return (
			AccountSetting::IS_ANCILLARY_ACTIVE or
			in_array(\structure\Structure::getConnected()['id'], AccountSetting::ANCILLARY_STRUCTURE_BETA)
		);

	}

	public static function isAncillaryWritable(): bool {
		return (self::isAncillaryOpen() and \structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity']);
	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Le plan d'un exercice clos est celui de ses comptes annuels et de son FEC : un libellé, un taux ou un
	 * compte retiré après la clôture changerait ce qu'ils disent sans laisser de trace. Chaque geste sur un
	 * compte, à l'écran comme sous une clé, s'éteint donc avec l'exercice (`acceptAccountingWrite()`).
	 */
	public function acceptUpdate(): bool {
		return $this['financialYear']->acceptAccountingWrite();
	}

	public function acceptDelete(): bool {
		return ($this->acceptUpdate() and $this['custom'] === TRUE and $this->isClassUsed() === FALSE);
	}

	private function isClassUsed(): bool {
		return $this['isUsed'] ?? AccountLib::isUsed($this['class']);
	}
	public function acceptUpdateDescription(): bool {
		return $this->acceptUpdate() and $this['visible'] and $this['custom'];
	}
	public function acceptUpdateJournalCode(): bool {
		return $this->acceptUpdate() and $this['visible'] and (mb_strlen($this['class']) > 2);
	}
	public function acceptUpdateVatRate(): bool {
		return $this->acceptUpdate() and ($this->acceptUpdateVatClass() or $this['vatClass'] !== NULL);
	}
	public function acceptUpdateVatClass(): bool {
		return $this->acceptUpdate() and $this['visible'] and $this['custom'];
	}
	public function acceptUpdateStatus(): bool {
		return $this->acceptUpdate() and $this['custom'];
	}
	public function acceptUpdateIncomeCategory(): bool {
		return (
			self::isAncillaryWritable() and
			$this['custom'] and
			$this->isIncomeClass() and
			$this['financialYear']->acceptAdd() and
			$this->isUsedOnClosedFinancialYear() === FALSE
		);
	}
	/**
	 * Une part de l'activité annexe se pose sur un compte de la liste, sur un exercice ouvert. Un exercice clos
	 * garde la sienne, que son résultat et sa liasse ont déjà comptée.
	 */
	public function acceptUpdateSharedIncomeCategory(): bool {
		return (
			self::isAncillaryWritable() and
			$this->isSharedClass() and
			$this['financialYear']->acceptAdd()
		);
	}
	public function isSharedClass(): bool {
		return (
			AccountLabelLib::isFromClasses($this['class'], AccountSetting::ANCILLARY_SHARED_CLASSES) and
			AccountLabelLib::isFromClasses($this['class'], AccountSetting::ANCILLARY_SHARED_EXCLUDED_CLASSES) === FALSE
		);
	}
	public function isInsuranceClass(): bool {
		return AccountLabelLib::isFromClass($this['class'], AccountSetting::CHARGE_INSURANCE_ACCOUNT_CLASS);
	}
	public function isShared(): bool {
		return $this['sharedIncomeCategory'] !== NULL;
	}
	public function isIncomeClass(): bool {
		return AccountLabelLib::isFromClasses($this['class'], [AccountSetting::CHARGE_ACCOUNT_CLASS, AccountSetting::PRODUCT_ACCOUNT_CLASS]);
	}
	public function isUsedOnClosedFinancialYear(): bool {
		$this->expects(['nOperationClosed']);
		return $this['nOperationClosed'] > 0;
	}
	public function isAncillary(): bool {
		return $this['incomeCategory'] !== NULL;
	}
	public function acceptMoveAncillary(): bool {
		return (
			self::isAncillaryWritable() and
			$this->isAncillary() and
			$this['financialYear']->acceptAdd()
		);
	}
	public function isActive(): bool {
		return $this->notEmpty() and $this['status'] === \account\Account::ACTIVE;
	}

	public function acceptDisable(): bool {
		return ($this->acceptUpdateStatus() and $this->isClassUsed() === FALSE);
	}

	public static function askByClass(string $class): mixed {
		return AccountLib::askByClass($class);
	}

	public function fetch(\structure\Structure $eStructure = new \structure\Structure(), \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): mixed {

		$this->expects(['class']);

		if($this['class'] === NULL) {

			return new Account();

		} else {

			if($eStructure->empty()) {
				$eStructure = \structure\Structure::getConnected();
			}
			return AccountLib::askByClass($this['class'], eStructure: $eStructure, eFinancialYear: $eFinancialYear);

		}

	}

	public static function properties(\PropertyList $l): void {

		// Le plan d'une structure naît avec son premier exercice (AccountLib::duplicateForFinancialYear())
		// et se lit par exercice : un compte sans exercice n'appartiendrait à aucun plan.
		$l->property('financialYear')
			->replaceCheck(function(?\financialYear\FinancialYear &$eFinancialYear): bool {

				if($eFinancialYear === NULL or $eFinancialYear->empty()) {
					return FALSE;
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

				return $eFinancialYear->notEmpty();

			})
			// `ModuleApi::create()` juge `acceptCreate()` sur l'élément vide, avant de savoir dans quel exercice le compte entre
			->addAfterCheck('closed', function(\financialYear\FinancialYear $eFinancialYear): bool {

				return $eFinancialYear->acceptAccountingWrite();

			});

		$l->property('class')
			->addAfterCheck('size', function(string $class): bool {

				return mb_strlen($class) > 3 and mb_strlen($class) <= 8;

			})
			// Des chiffres seuls : `is_numeric()` laissait passer « 401.1 » et « 1e10 », que le plan ne connaît pas
			->addAfterCheck('numeric', function(string $class): bool {

				return ctype_digit($class);

			})
			->addAfterCheck('duplicate', function(string $class, \PropertyList $l): bool {

				$l->skipIfInvalid('financialYear');

				return Account::model()
					->whereClass($class)
					->whereFinancialYear(fn() => $this['financialYear'], if: ($l->for === 'update' or $l->isBuilt('financialYear')))
					->whereId('!=', fn() => $this['id'], if: $l->for === 'update')
					->count() === 0;

			})
			->addAfterCheck('unknown', function(string $class): bool {

				return AccountLabelLib::isValid($class);

			})
			// Le numéro d'un tiers se compare au compte tel que le journal l'écrit, complété par des 0 jusqu'à 8
			->addAfterCheck('takenByThirdParty', function(string $class): bool {

				return \thirdParty\ThirdPartyLib::isAccountNumberTaken(AccountLabelLib::pad($class)) === FALSE;

			})
			// La balance regroupe les comptes par le début de leur libellé au journal, complété à 8 : un compte
			// dont ce libellé commence le numéro d'un tiers se mêlerait à lui, 4118 comme 41180000.
			->addAfterCheck('extendsThirdParty', function(string $class): bool {

				return \thirdParty\ThirdPartyLib::isAccountNumberOverlapping(AccountLabelLib::pad($class)) === FALSE;

			});

		$l->property('description')
			->addAfterCheck('fec', function(string $description): bool {

				return \financialYear\FecLib::acceptLabel($description);

			});

		$l->property('vatClass')
			->addAfterCheck('prefix', function(?string $vatClass): bool {

				return $vatClass === NULL or str_starts_with($vatClass, AccountSetting::VAT_CLASS);

			})
			->addAfterCheck('consistency', function(?string &$vatClass, \PropertyList $l): bool {

				if($vatClass === NULL or $l->isBuilt('financialYear') === FALSE or $l->isBuilt('vatClass') === FALSE) {
					return TRUE;
				}

				$eAccountVatDb = AccountLib::askByClass($vatClass, $this['financialYear']);
				if($eAccountVatDb->empty()) {
					return FALSE;
				}

				// Cohérence avec la classe de départ
				if(
					(AccountLabelLib::isFromClass($this['class'], AccountSetting::PRODUCT_ACCOUNT_CLASS) and
					AccountLabelLib::isFromClass($vatClass, AccountSetting::VAT_SELL_CLASS_PREFIX) === FALSE) or
					(AccountLabelLib::isFromClass($this['class'], AccountSetting::CHARGE_ACCOUNT_CLASS) and
					AccountLabelLib::isFromClass($vatClass, AccountSetting::VAT_BUY_CLASS_PREFIX) === FALSE) or
					(AccountLabelLib::isFromClass($this['class'], AccountSetting::ASSET_GENERAL_CLASS) and
					AccountLabelLib::isFromClass($vatClass, AccountSetting::VAT_ASSET_CLASS) === FALSE)
				) {
					return FALSE;
				}

				return TRUE;

			});

		$l->property('vatRate')
			// Le formulaire poste la place du taux dans la grille de la zone, l'API le taux lui-même, celui qu'elle rend en lecture
			->addAfterCast('known', function(?float &$vatRate, \PropertyList $l): bool {

				if($vatRate === NULL) {
					return TRUE;
				}

				$vatRates = \product\ProductSetting::getVatRates(\structure\Structure::getConnected());

				if($l->origin === 'api') {

					foreach($vatRates as $rate) {
						if($rate !== NULL and (float)$rate === $vatRate) {
							return TRUE;
						}
					}

					return FALSE;

				}

				if(array_key_exists($vatRate, $vatRates)) {
					$vatRate = $vatRates[$vatRate];
					return TRUE;
				}

				return FALSE;

			})
			->addAfterCheck('checkConsistency', function(?float &$vatRate, \PropertyList $l): bool {

				if($vatRate === NULL) {
					return TRUE;
				}

				return $l->for === 'create' or $this->acceptUpdateVatClass() or $this['vatClass'] !== NULL;

			});

		$l->property('thirdParty')
			->addAfterCheck('unknown', function(?\thirdParty\ThirdParty &$eThirdParty): bool {

				if($eThirdParty->empty()) {
					return TRUE;
				}

				$eThirdParty = \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

				return $eThirdParty->notEmpty();

			})
			->addAfterCheck('associate', function(\thirdParty\ThirdParty $eThirdParty, \PropertyList $l): bool {

				if($l->isBuilt('class') === FALSE) {
					return TRUE;
				}

				if(AccountLabelLib::isFromClass($this['class'], AccountSetting::ASSOCIATE_ACCOUNT_CLASS) === FALSE) {
					return TRUE;
				}

				return $eThirdParty->notEmpty();

			});

		$l->property('incomeCategory')
			->addAfterCast('agricultural', function(?string &$incomeCategory, \PropertyList $l): bool {

				// Le navigateur poste encore le radio coché des catégories masquées après un retour sur « non »
				if(($l->input['ancillary'] ?? NULL) === '0') {
					$incomeCategory = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('required', function(?string $incomeCategory, \PropertyList $l): bool {

				return ($incomeCategory !== NULL or ($l->input['ancillary'] ?? NULL) !== '1');

			})
			->addAfterCheck('incomeClass', function(?string $incomeCategory, \PropertyList $l): bool {

				if($incomeCategory === NULL or $l->isBuilt('class') === FALSE) {
					return TRUE;
				}

				return $this->isIncomeClass();

			})
			->addAfterCheck('prefixCrossing', function(?string $incomeCategory, \PropertyList $l): bool {

				if($incomeCategory === NULL or $l->isBuilt('class') === FALSE or $l->isBuilt('financialYear') === FALSE) {
					return TRUE;
				}

				$eAccountParent = AccountLib::getParent($this);

				foreach(AccountSetting::ANCILLARY_FORBIDDEN_PREFIXES as $prefix) {
					if(
						str_starts_with($this['class'], $prefix) and
						($eAccountParent->empty() or str_starts_with($eAccountParent['class'], $prefix) === FALSE)
					) {
						return FALSE;
					}
				}

				return TRUE;

			});

		$l->property('sharedIncomeCategory')
			->addAfterCast('agricultural', function(?string &$sharedIncomeCategory): bool {

				// Un compte rangé en entier dans une catégorie y est déjà à 100 % : une part le compterait deux
				// fois. incomeCategory se construit avant (AccountLib::getPropertiesUpdate())
				if($this['incomeCategory'] !== NULL) {
					$sharedIncomeCategory = NULL;
				}

				return TRUE;

			})
			/**
			 * Une catégorie sans compte rangé sur l'exercice n'a pas de résultat où porter la part, sauf celle
			 * que le compte porte déjà, lue avant que la construction ne la remplace.
			 */
			->addAfterCheck('declared', function(?string $sharedIncomeCategory): bool {

				if($sharedIncomeCategory === NULL) {
					return TRUE;
				}

				return array_key_exists($sharedIncomeCategory, AccountLib::getAncillaryCategories($this['financialYear'], $this['sharedIncomeCategory']));

			});

		$l->property('sharedPartPercent')
			->addAfterCast('agricultural', function(?float &$sharedPartPercent): bool {

				// sharedIncomeCategory se construit avant : sans catégorie, la part postée par le champ masqué tombe
				if($this['sharedIncomeCategory'] === NULL) {
					$sharedPartPercent = NULL;
				}

				return TRUE;

			})
			->required(fn(\PropertyList $l): bool => ($this['sharedIncomeCategory'] !== NULL));

		$l->property('status')
			->replaceCheck(function(?string $status): bool {

				// DELETED n'est produit par aucun écran : l'écarter ici tient les gardes suivantes exhaustives
				return (Account::model()->check('status', $status) and $status !== Account::DELETED);

			})
			->addAfterCheck('used', function(?string $status): bool {

				// Le callback tourne avant status.set : la réactivation d'un compte employé reste ouverte
				if($status !== Account::INACTIVE) {
					return TRUE;
				}

				return $this->acceptDisable();

			});

	}

}
?>
