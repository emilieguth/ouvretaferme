<?php
namespace financialYear;

class Inventory extends InventoryElement {

	/**
	 * L'inventaire appartient à son exercice : c'est lui qui décide si on peut encore l'écrire, et
	 * lui seul — un exercice clôturé ou pas encore terminé ferme la saisie.
	 */
	public function canRead(): bool {

		$this->expects(['financialYear']);

		return $this['financialYear']->canRead();

	}

	/**
	 * Écrire une ligne, c'est écrire en comptabilité : la supprimer efface ses écritures de stock. Le
	 * droit de lire ne suffit donc pas, et le refus se dit par le droit, pas par l'état de l'exercice.
	 */
	public function canWrite(): bool {

		$this->expects(['financialYear']);

		return $this['financialYear']->canWrite();

	}

	public function acceptWrite(): bool {

		$this->expects(['financialYear']);

		return $this['financialYear']->acceptInventory();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('accountLabel')
			// Le plan de comptes se désigne par classes (« 37 », « 603 »), les écritures par comptes à
			// huit chiffres, et c'est la classe que rend l'autocomplétion. Normaliser ici plutôt que
			// chez l'appelant : sinon le web et l'API enregistrent deux formes du même compte, et la
			// ligne d'inventaire cesse de correspondre à ses écritures.
			->addAfterCast('pad', function(mixed &$accountLabel): bool {

				$accountLabel = \account\AccountLabelLib::pad((string)$accountLabel);

				return TRUE;

			})
			// Un inventaire ne porte que sur un compte de stock. Sans ce garde, un POST forgé logerait
			// un montant sur n'importe quel compte du plan, et l'écriture partirait avec. La
			// dépréciation 39x est écartée : elle se traite par une reprise, pas par un comptage.
			->addAfterCheck('stock', function(string $accountLabel): bool {

				return (
					str_starts_with($accountLabel, (string)\account\AccountSetting::STOCK_GENERAL_CLASS) and
					str_starts_with($accountLabel, (string)\account\AccountSetting::STOCK_DEPRECIATION_CLASS) === FALSE
				);

			});

		$l->property('variationAccountLabel')
			->addAfterCast('pad', function(mixed &$variationAccountLabel): bool {

				// Vide ne vaut pas le compte 00000000 mais « aucun choix » : c'est alors la racine 603
				// ou 713 qui s'appliquera, ce que getLine() sait faire.
				$variationAccountLabel = ((string)$variationAccountLabel === '')
					? NULL
					: \account\AccountLabelLib::pad((string)$variationAccountLabel);

				return TRUE;

			})
			// La contrepartie suit l'origine du stock : 603 pour ce qui a été acheté, 713 pour ce qui a
			// été produit. La famille se déduit du compte de stock, ce que build() sait faire puisqu'il
			// l'a sous la main — l'autocomplétion filtre déjà côté écran, mais elle ne protège de rien.
			->addAfterCheck('variation', function(?string $variationAccountLabel): bool {

				if($variationAccountLabel === NULL) {
					return TRUE;
				}

				$accountLabel = $this['accountLabel'] ?? NULL;

				if($accountLabel === NULL) {
					return FALSE;
				}

				return InventoryLib::isInVariationClass($accountLabel, $variationAccountLabel);

			});

	}

}
?>
