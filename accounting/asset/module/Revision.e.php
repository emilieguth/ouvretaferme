<?php
namespace asset;

class Revision extends RevisionElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public static function properties(\PropertyList $l): void {

		$l->property('date')
			->addAfterCheck('inconsistent', function(?string $date): bool {
				/**
				 * Une révision se date au premier jour de l'exercice courant, qui doit être ouvert. La date
				 * n'est donc pas un choix : le formulaire l'impose, ce callback la vérifie.
				 *
				 * Deux raisons, et la première est un calcul faux : la base enregistrée est la valeur
				 * nette comptable à l'ouverture de l'exercice, la seule qui ait un sens tant que la
				 * dotation de l'année n'est pas passée, alors que la durée résiduelle se compte jusqu'à la
				 * date de la révision. Une date en cours d'exercice étale donc une base d'ouverture sur
				 * une durée déjà entamée — mesuré sur un cas réel, 26,67 % au lieu de 24 %. La seconde est
				 * comptable : une révision décidée en cours d'exercice s'applique à l'exercice entier.
				 *
				 * Un exercice ouvert autre que le courant est refusé lui aussi : deux exercices peuvent
				 * être ouverts en même temps, et réviser sur celui qu'on n'a pas sous les yeux — qui peut
				 * déjà porter ses dotations — donnerait un plan que l'écran ne montre pas.
				 */

				if($date === NULL) {
					return FALSE;
				}

				$eFinancialYear = \structure\Structure::getConnected()['eFinancialYear'] ?? new \financialYear\FinancialYear();

				if($eFinancialYear->empty() or $eFinancialYear->isClosed()) {
					return FALSE;
				}

				/**
				 * Une dépréciation se constate à l'inventaire, à la clôture de l'exercice, mais le plan
				 * révisé ne s'applique qu'à partir du suivant : sa date porte donc au premier jour de
				 * l'exercice d'APRÈS, qui n'existe pas encore en base au moment de la saisie. La règle
				 * commune (premier jour de l'exercice courant) la rejetterait.
				 *
				 * Ce qu'on vérifie à la place reste la propriété qui fait la justesse du calcul : la
				 * date ouvre un exercice, elle ne tombe pas au milieu. Le lendemain de la clôture
				 * courante est le seul premier jour connaissable sans l'exercice suivant.
				 */
				if($this['type'] === Revision::DEPRECIATION) {
					return ($date === date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day')));
				}

				return ($date === $eFinancialYear['startDate']);

			});

		$l->property('durationNew')
			->replaceCheck(function(?int $durationNew): bool {

				if($durationNew === NULL) {
					return TRUE;
				}

				return ($durationNew >= 1 and $durationNew <= AssetSetting::AMORTIZATION_DURATION_MAX);

			})
			/**
			 * Le dégressif exige trois ans, comme à la création (economicDuration.degressive) : la
			 * fiche arrive posée par getCreateElement avant le build, c'est là qu'on lit son mode.
			 */
			->addAfterCheck('degressive', function(?int $durationNew): bool {

				$eAsset = $this['asset'] ?? NULL;

				if($durationNew === NULL or $eAsset === NULL or ($eAsset['economicMode'] ?? NULL) !== Asset::DEGRESSIVE) {
					return TRUE;
				}

				return ($durationNew >= 36);

			});

	}

	/**
	 * La révision qui ouvre le plan de la part conservée d'une cession partielle
	 * (`DepreciationLib::copyToKeptAsset()`) : une révision de dépréciation que la scission pose sans
	 * avoir constaté de perte, donc sans dépréciation.
	 */
	public function isPartialDisposal(): bool {

		$this->expects(['type', 'depreciation']);

		return ($this['type'] === Revision::DEPRECIATION and $this['depreciation']->empty());

	}

}
?>
