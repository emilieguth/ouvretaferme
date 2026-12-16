<?php
namespace financialYear;

class Reconciliation extends ReconciliationElement {

	/**
	 * Le rapprochement appartient à son exercice, comme l'affectation du résultat : c'est lui qui
	 * décide si la clôture est encore ouverte à la saisie.
	 */
	public function canRead(): bool {

		$this->expects(['financialYear']);

		return $this['financialYear']->canRead();

	}

	public function acceptWrite(): bool {

		$this->expects(['financialYear']);

		return $this['financialYear']->acceptCheck();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('accountLabel')
			// Le compte vient de la balance, où il est déjà à huit chiffres, mais la normalisation
			// tient aussi pour un appel qui aurait posé la racine : vérifier une forme et enregistrer
			// l'autre ferait deux lignes pour un seul compte, que l'index unique ne verrait pas.
			->addAfterCast('pad', function(mixed &$accountLabel): bool {

				$accountLabel = \account\AccountLabelLib::pad((string)$accountLabel);

				return TRUE;

			});

		$l->property('checkKey')
			->replaceCheck(function(string $checkKey): bool {

				return in_array($checkKey, ReconciliationLib::CHECK_KEYS);

			});

		$l->property('amount')
			// Le schéma borne le montant à zéro, ce qui vaut pour toutes les pièces sauf le relevé
			// bancaire, qui peut finir à découvert. La vérification ne garde donc que la borne haute, et
			// le signe se juge à l'étape suivante, point par point.
			->replaceCheck(function(?float $amount): bool {

				[, $max] = Reconciliation::model()->getPropertyRange('amount');

				return ($amount === NULL or abs($amount) <= $max);

			})
			// Zéro passe, et c'est voulu : un emprunt soldé au 31/12 vaut bien 0,00 € au tableau de la
			// banque, et c'est une information, pas une ligne vide. Ce qui n'en est pas une, c'est le
			// champ laissé vide, que la page retire avant d'arriver ici. Les autres pièces disent un
			// montant que le sens du compte oriente ; seul le relevé porte son signe.
			->addAfterCheck('positive', function(float $amount): bool {

				return ($this['checkKey'] === ReconciliationLib::CHECK_BANK or round($amount, 2) >= 0);

			});

	}

}
?>
