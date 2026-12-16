<?php
namespace help;

class Year extends YearElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function isMicro(): bool {

		$this->expects(['taxSystem']);

		return in_array($this['taxSystem'], [Year::MICRO_BA, Year::MICRO_ENTREPRISE]);

	}

	public function isGaec(): bool {

		$this->expects(['accountingHelp' => ['structure' => ['legalCategory']]]);

		return ($this['accountingHelp']['structure']['legalCategory'] === \structure\StructureSetting::CATEGORIE_GAEC);

	}

	public static function properties(\PropertyList $l): void {

		// Comme `FinancialYear` (`taxSystem.general`) : hors de leur liste, les réels hors bénéfice agricole n'existent pas
		$l->property('taxSystem')
			->addAfterCheck('general', function(?string $taxSystem): bool {
				return (
					in_array($taxSystem, [Year::REEL_SIMPLIFIE_GENERAL, Year::REEL_NORMAL_GENERAL], TRUE) === FALSE or
					\financialYear\FinancialYear::isTaxSystemGeneralOpen()
				);
			});

		$l->property('accountingMode')
			->addAfterCast('micro', function(?string &$accountingMode, \PropertyList $l): bool {

				if($l->isBuilt('taxSystem') and $this->isMicro() === FALSE) {
					$accountingMode = Year::ACCOUNTING;
				}

				return TRUE;

			});

		// Les deux règles de l'exercice comptable (`FinancialYear.e.php`, `accountingType.reelNormal` et
		// `.cashReceipts`), recopiées parce que la demande porte ses propres constantes : le réel normal
		// impose l'engagement (CGI art. 72 à 73 E), le livre des recettes la trésorerie.
		$l->property('accountingType')
			->addAfterCast('reelNormal', function(?string &$accountingType, \PropertyList $l): bool {

				if($l->isBuilt('taxSystem') and in_array($this['taxSystem'], [Year::BA_REEL_NORMAL, Year::REEL_NORMAL_GENERAL], TRUE)) {
					$accountingType = Year::ACCRUAL;
				}

				return TRUE;

			})
			->addAfterCast('cashReceipts', function(?string &$accountingType, \PropertyList $l): bool {

				$l->skipIfInvalid('accountingMode');

				if($l->isBuilt('accountingMode') and $this['accountingMode'] === Year::CASH_RECEIPTS) {
					$accountingType = Year::CASH;
				}

				return TRUE;

			})
			// Propre à la demande, dont la colonne est nullable pour les exercices déclarés avant elle : au
			// plan comptable, le type se choisit comme à la création d'un exercice, où il est exigé. Une
			// étape après le check et non `->required(fn)`, qui juge avant le cast : elle refuserait le
			// réel normal et le livre des recettes postés vides, que `reelNormal` et `cashReceipts` remplissent.
			->addAfterCheck('chosen', function(?string $accountingType, \PropertyList $l): bool {

				$l->skipIfInvalid('accountingMode');

				return ($accountingType !== NULL or $this['accountingMode'] !== Year::ACCOUNTING);

			});

		foreach(['gaecFormat', 'associates'] as $property) {

			$l->property($property)
				->addAfterCast('gaec', function(mixed &$value): bool {

					if($this->isGaec() === FALSE) {
						$value = NULL;
					}

					return TRUE;

				})
				->addAfterCheck('required', function(mixed $value): bool {

					return ($this->isGaec() === FALSE or ($value !== NULL and $value !== 0));

				});

		}

	}

}
?>