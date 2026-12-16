<?php
namespace journal;

class PatternLine extends PatternLineElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Les règles qui nomment elles-mêmes leur compte de TVA.
	 *
	 * C'est ce qui les sépare de VAT_RULES_WITH_VAT, où figure aussi VAT_STD : celle-là dit « la TVA
	 * du compte », donc elle ne désigne rien quand le compte n'en a pas, et OperationLib::manageVat()
	 * la refuse alors par `vatStd.unknown`.
	 */
	const VAT_RULES_WITH_ACCOUNT = [
		PatternLine::VAT_STD_COLLECTED,
		PatternLine::VAT_STD_DEDUCTIBLE,
		PatternLine::VAT_AUTO_LIQUIDATION,
	];

	/**
	 * Cette ligne peut-elle porter de la TVA ?
	 *
	 * Le compte y suffit quand le plan lui donne une classe de TVA. Sinon, la règle de la ligne peut
	 * la lui donner : OperationLib::manageVat() la fait primer sur le compte, ce qui permet de saisir
	 * une écriture à TVA sur un compte que le plan dit exonéré. Une trame rejoue cette saisie, elle ne
	 * peut donc pas être plus stricte qu'elle.
	 *
	 * Un compte qui ne propose aucune règle (cession d'immobilisation, AccountUi::getVatRuleByAccount())
	 * ne tire pas la TVA de son compte de TVA sans qu'une règle soit choisie : rien n'est pré-rempli. La
	 * règle « Avec TVA », qui lit ce compte de TVA, l'ouvre comme à la saisie, de même que les règles
	 * qui nomment le leur.
	 */
	public static function acceptsVat(string $accountNumber, ?string $vatRule = NULL): bool {

		$eAccount = \account\AccountLib::askByClass($accountNumber);

		if(
			$eAccount['vatClass'] !== NULL and
			(
				$vatRule === self::VAT_STD or
				\account\AccountUi::getVatRuleByAccount($eAccount, new \financialYear\FinancialYear()) !== NULL
			)
		) {
			return TRUE;
		}

		return in_array($vatRule, self::VAT_RULES_WITH_ACCOUNT, TRUE);

	}

	/**
	 * Les règles sous lesquelles une écriture peut porter de la TVA.
	 *
	 * Le complément des règles exonérées, et non leur inverse écrit à la main : la liste suit celle
	 * que OperationLib::manageVat() traite avant de refuser, qui fait autorité au moment
	 * d'enregistrer. Une règle absente d'ici dit « pas de TVA », et une valeur de TVA sous une de
	 * ces règles-là est refusée à l'écriture.
	 */
	const VAT_RULES_WITH_VAT = [
		PatternLine::VAT_STD,
		PatternLine::VAT_STD_COLLECTED,
		PatternLine::VAT_STD_DEDUCTIBLE,
		PatternLine::VAT_AUTO_LIQUIDATION,
	];

	/**
	 * La règle de TVA que le compte impose quand la ligne n'en choisit aucune.
	 *
	 * Pendant de getAccountVatRate() : le champ est facultatif et son absence vaut « la règle du
	 * compte », qu'il faut donc savoir résoudre pour contrôler la ligne. L'exercice ne sert pas au
	 * calcul (AccountUi::getVatRuleByAccount() ne lit que la classe et le compte de TVA), et une
	 * trame n'en désigne aucun : elle n'est pas datée.
	 */
	public static function getAccountVatRule(string $accountNumber): ?string {

		$eAccount = \account\AccountLib::askByClass($accountNumber);

		if($eAccount->empty()) {
			return NULL;
		}

		return \account\AccountUi::getVatRuleByAccount($eAccount, new \financialYear\FinancialYear());

	}

	public static function getAccountVatRate(string $accountNumber): ?float {

		$eAccount = \account\AccountLib::askByClass($accountNumber);

		if($eAccount->empty() or $eAccount['vatClass'] === NULL) {
			return NULL;
		}

		// Un compte qui ne propose aucune règle laisse la structure choisir le taux, comme la règle
		if(\account\AccountUi::getVatRuleByAccount($eAccount, new \financialYear\FinancialYear()) === NULL) {
			return NULL;
		}

		if($eAccount['vatRate'] !== NULL) {
			return $eAccount['vatRate'];
		}

		$eAccountVat = \account\AccountLib::askByClass($eAccount['vatClass']);

		return $eAccountVat->notEmpty() ? $eAccountVat['vatRate'] : NULL;

	}

	public static function properties(\PropertyList $l): void {

		$l->property('accountNumber')
			->addAfterCheck('notExists', function(?string $accountNumber): bool {

				if($accountNumber === NULL) {
					return FALSE;
				}

				return \account\AccountLib::askByClass($accountNumber)->notEmpty();

			});

		$l->property('accountLabel')
			->addAfterCheck('inconsistency', function(?string &$accountLabel, \PropertyList $l): bool {

				if($l->isBuilt('accountNumber') === FALSE) {
					return TRUE;
				}

				$accountLabel = \account\AccountLabelLib::pad($accountLabel);

				return \account\AccountLabelLib::isFromClass($accountLabel, $this['accountNumber']);

			});

		$l->property('amountValue')
			->addAfterCheck('missing', function(?float $amountValue, \PropertyList $l): bool {

				if($l->isBuilt('amountMode') === FALSE) {
					return TRUE;
				}

				return ($this['amountMode'] !== PatternLine::PERCENTAGE or $amountValue !== NULL);

			})
			->addAfterCheck('unexpected', function(?float $amountValue, \PropertyList $l): bool {

				if($l->isBuilt('amountMode') === FALSE) {
					return TRUE;
				}

				return ($this['amountMode'] === PatternLine::PERCENTAGE or $amountValue === NULL);

			});

		$l->property('amountFixed')
			->addAfterCheck('missing', function(?float $amountFixed, \PropertyList $l): bool {

				if($l->isBuilt('amountMode') === FALSE) {
					return TRUE;
				}

				return ($this['amountMode'] !== PatternLine::FIXED_AMOUNT or $amountFixed !== NULL);

			})
			->addAfterCheck('unexpected', function(?float $amountFixed, \PropertyList $l): bool {

				if($l->isBuilt('amountMode') === FALSE) {
					return TRUE;
				}

				return ($this['amountMode'] === PatternLine::FIXED_AMOUNT or $amountFixed === NULL);

			});

		$l->property('vatRate')
			// La règle se lit dans l'entrée et non sur l'élément : PatternLineLib::getPropertiesUpdate()
			// construit `vatRule` après `vatRate`, donc $this ne la porte pas encore ici.
			->addAfterCheck('notAllowed', function(?float $vatRate, \PropertyList $l): bool {

				if($l->isBuilt('accountNumber') === FALSE or $vatRate === NULL) {
					return TRUE;
				}

				return self::acceptsVat($this['accountNumber'], $l->input['vatRule'] ?? NULL);

			})
			->addAfterCheck('unexpected', function(?float $vatRate, \PropertyList $l): bool {

				if($l->isBuilt('amountMode') === FALSE) {
					return TRUE;
				}

				return ($this['amountMode'] !== PatternLine::VAT_COMPLEMENT or $vatRate === NULL);

			});

		$l->property('vatCoefficient')
			->addAfterCheck('notAllowed', function(?float $vatCoefficient, \PropertyList $l): bool {

				if($l->isBuilt('accountNumber') === FALSE or $vatCoefficient === NULL) {
					return TRUE;
				}

				return self::acceptsVat($this['accountNumber'], $l->input['vatRule'] ?? NULL);

			})
			->addAfterCheck('unexpected', function(?float $vatCoefficient, \PropertyList $l): bool {

				if($l->isBuilt('amountMode') === FALSE) {
					return TRUE;
				}

				return ($this['amountMode'] !== PatternLine::VAT_COMPLEMENT or $vatCoefficient === NULL);

			})
			->addAfterCheck('missing', function(?float $vatCoefficient, \PropertyList $l): bool {

				if($l->isBuilt('vatRate') === FALSE or $this['vatRate'] === NULL) {
					return TRUE;
				}

				return ($vatCoefficient !== NULL);

			});

		$l->property('vatRule')
			->addAfterCheck('unexpected', function(?string $vatRule, \PropertyList $l): bool {

				if($l->isBuilt('amountMode') === FALSE) {
					return TRUE;
				}

				return ($this['amountMode'] !== PatternLine::VAT_COMPLEMENT or $vatRule === NULL);

			})
			->addAfterCheck('needsVat', function(?string $vatRule, \PropertyList $l): bool {

				if($vatRule !== PatternLine::VAT_AUTO_LIQUIDATION or $l->isBuilt('vatCoefficient') === FALSE) {
					return TRUE;
				}

				return ($this['vatCoefficient'] !== NULL);

			})
			->addAfterCheck('needsFullVat', function(?string $vatRule, \PropertyList $l): bool {

				if(
					$vatRule !== PatternLine::VAT_AUTO_LIQUIDATION or
					$l->isBuilt('vatCoefficient') === FALSE or
					$this['vatCoefficient'] === NULL
				) {
					return TRUE;
				}

				return ((float)$this['vatCoefficient'] === 100.0);

			});

	}

}
?>
