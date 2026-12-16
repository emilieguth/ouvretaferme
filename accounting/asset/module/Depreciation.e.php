<?php
namespace asset;

class Depreciation extends DepreciationElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Une dotation ou une reprise se décide à l'inventaire d'un exercice ouvert, et ne s'écrit au journal
	 * qu'à sa clôture (`DepreciationLib::write()`). Sur un exercice clos, elle resterait hors du journal et
	 * ouvrirait une révision du plan sur des comptes déjà arrêtés : l'écran n'y offre plus le geste, et une
	 * requête directe sur la page est refusée ici sans message. Le livre des recettes n'a pas cette clôture :
	 * le mouvement n'y atteindrait jamais le journal, et il est refusé de la même façon.
	 */
	public function acceptWrite(): bool {

		$this->expects(['financialYear']);

		return (
			$this['financialYear']->acceptAdd() and
			$this['financialYear']->isCashReceipts() === FALSE
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('amount')
			/**
			 * La dépréciation d'un fonds commercial ne se reprend jamais (PCG art. 214-19), au 207 comme au 2071 :
			 * l'écran ne propose pas la reprise (`Asset::acceptRecover()`), et une requête directe est refusée ici.
			 * Seule la sortie du fonds solde le 29 (PCG art. 1212-29).
			 */
			->addAfterCheck('goodwill', function(?float $amount): bool {

				return (
					$this['way'] !== Depreciation::RECOVERY or
					$this['asset']->isGoodwill() === FALSE
				);

			})
			/**
			 * Une dépréciation ne peut pas dépasser la valeur nette comptable : au-delà, la valeur au
			 * bilan deviendrait négative. Le plafond est la valeur nette à la clôture, dotation de
			 * l'exercice et valeur résiduelle comprises, puisque c'est cette valeur-là que la
			 * dépréciation vient corriger (PCG art. 214-5 et 214-6).
			 *
			 * La fiche et l'exercice arrivent posés par getCreateElement, avant le build.
			 */
			->addAfterCheck('ceiling', function(?float $amount): bool {

				$eAsset = $this['asset'] ?? NULL;
				$eFinancialYear = $this['financialYear'] ?? NULL;

				if($amount === NULL or $eAsset === NULL or $eFinancialYear === NULL) {
					return TRUE;
				}

				if($amount <= 0) {
					return FALSE;
				}

				// Le plafond dépend du sens : une dotation ne peut pas dépasser la valeur nette du bien,
				// une reprise ne peut pas porter cette valeur au-dessus de celle du plan initial. Les
				// deux bornes sont posées par la page, qui les calcule ; l'élément ne fait que les lire.
				return match($this['way']) {
					Depreciation::DOTATION => ($amount <= DepreciationLib::getNetValueAtClosing($eAsset, $eFinancialYear)),
					Depreciation::RECOVERY => ($amount <= (float)($eAsset['recoverableAmount'] ?? 0)),
				};

			})
			/**
			 * À la date de cession, la dépréciation d'un bien se solde (PCG art. 1212-29), et c'est la sortie
			 * qui l'écrit. Après elle, le bien n'est plus à l'actif, et aucune clôture ne le teste plus
			 * (PCG art. 214-15) : une dotation ou une reprise datée de ce jour ou d'après n'a pas d'objet, la
			 * part cédée d'une cession partielle comprise. La date ne se poste pas, la page la pose.
			 */
			->addAfterCheck('disposed', function(?float $amount): bool {

				$eAsset = $this['asset'];

				return (
					$eAsset->isDisposed() === FALSE or
					$this['date'] < $eAsset['endedDate']
				);

			});

		$l->property('nonDeductible')
			/**
			 * La part non déductible est une part de la dépréciation : positive ou nulle, au plus son montant.
			 * Le montant est construit avant elle.
			 */
			->addAfterCheck('ceiling', function(?float $nonDeductible): bool {

				// build() ne pose pas un montant qu'il refuse, et son erreur suffit : la part ne se compare à rien
				if($this->offsetExists('amount') === FALSE) {
					return TRUE;
				}

				return (
					$nonDeductible !== NULL and
					$nonDeductible >= 0.0 and
					$nonDeductible <= (float)$this['amount']
				);

			});

		$l->property('reason')
			/**
			 * Le motif n'est pas documentaire : c'est lui qui porte la justification qui rend la
			 * dotation déductible — un événement particulier, une valeur de marché, une expertise.
			 * L'exiger à la saisie évite d'avoir à le reconstituer à la clôture.
			 */
			->addAfterCheck('required', function(?string $reason): bool {

				return (trim((string)$reason) !== '');

			});

	}

}
?>
