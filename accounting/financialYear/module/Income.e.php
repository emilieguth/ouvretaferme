<?php
namespace financialYear;

/**
 * Les recettes d'une année civile que Ouvretaferme n'a pas, saisies une fois pour les seuils de l'activité annexe
 * (R17, B6-8) et pour celui du réel normal, qui ne lit que l'activité agricole. Une ligne par année et par
 * catégorie, l'activité agricole comprise.
 *
 * Les deux montants sont ceux de toute la catégorie. La part soumise à la TVA ne vaut que pour une catégorie annexe
 * (B6-A1), les aides et subventions que pour l'activité agricole : la colonne qui ne vaut pas pour la catégorie
 * n'est pas construite (`getPropertiesByCategory()`), et garde le NULL du schéma.
 */
class Income extends IncomeElement {

	/** Les catégories annexes, dans l'ordre du livre-journal des recettes (`IncomeBookLib::CATEGORIES`). */
	const ANCILLARY = [Income::COMMERCIAL_SALES, Income::COMMERCIAL_SERVICES, Income::COMMERCIAL_FURNISHED_CLASSIFIED, Income::COMMERCIAL_FURNISHED, Income::NON_COMMERCIAL];

	/** Les catégories annexes commerciales, les seules que compte le seuil de l'impôt sur les sociétés (CGI 206, 2). */
	const COMMERCIAL = [Income::COMMERCIAL_SALES, Income::COMMERCIAL_SERVICES, Income::COMMERCIAL_FURNISHED_CLASSIFIED, Income::COMMERCIAL_FURNISHED];

	/** L'activité agricole d'abord, puis les catégories annexes. */
	const CATEGORIES = [Income::AGRICULTURAL, ...Income::ANCILLARY];

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	// La saisie sert les seuils de l'activité annexe, qu'on ne voit pas hors de la porte, et ceux qui lisent l'activité agricole seule (`IncomeLib::isAgriculturalWritable()`)
	public function acceptWrite(): bool {
		return (\account\Account::isAncillaryWritable() or IncomeLib::isAgriculturalWritable());
	}

	public function isAgricultural(): bool {

		$this->expects(['incomeCategory']);

		return ($this['incomeCategory'] === Income::AGRICULTURAL);

	}

	/** Ce qui se saisit pour une catégorie : l'année et la catégorie se posent par le Lib, jamais par le formulaire. */
	public static function getPropertiesByCategory(string $incomeCategory): array {

		return match($incomeCategory) {
			Income::AGRICULTURAL => ['amountExcludingVat', 'amountIncludingVat', 'amountSubsidy'],
			Income::COMMERCIAL_SALES, Income::COMMERCIAL_SERVICES, Income::COMMERCIAL_FURNISHED_CLASSIFIED, Income::COMMERCIAL_FURNISHED, Income::NON_COMMERCIAL => ['amountExcludingVat', 'amountIncludingVat', 'amountTaxableIncludingVat'],
		};

	}

	/**
	 * Les bornes entre montants d'une même ligne : une recette TTC ne passe pas sous son HT, et la part soumise
	 * à la TVA ou les aides, qui sont comprises dans la ligne, ne la dépassent pas. Une borne ne se lit que si
	 * le montant auquel elle se compare a été construit sans erreur : le refus de celui-ci est déjà dit.
	 *
	 * Le TTC se pose même quand le HT est refusé : il est lui-même la référence de la part soumise à la TVA, et
	 * un `skipIfNotBuilt()` l'aurait laissé sans valeur, ce qui aurait tu le refus de cette part jusqu'à l'envoi
	 * suivant.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('amountIncludingVat')
			->addAfterCheck('excludingVat', function(float $amountIncludingVat, \PropertyList $l): bool {

				if($l->isBuilt('amountExcludingVat') === FALSE) {
					return TRUE;
				}

				return ($amountIncludingVat >= $this['amountExcludingVat']);

			});

		$l->property('amountTaxableIncludingVat')
			// Vide vaut zéro (B6-A1), comme les aides : une catégorie sans recette taxée, une année sans aide, n'ont rien à y écrire
			->addAfterCast('empty', function(mixed &$amountTaxableIncludingVat): bool {

				$amountTaxableIncludingVat ??= 0.0;

				return TRUE;

			})
			->addAfterCheck('includingVat', function(float $amountTaxableIncludingVat, \PropertyList $l): bool {

				$l->skipIfNotBuilt('amountIncludingVat');

				return ($amountTaxableIncludingVat <= $this['amountIncludingVat']);

			});

		$l->property('amountSubsidy')
			->addAfterCast('empty', function(mixed &$amountSubsidy): bool {

				$amountSubsidy ??= 0.0;

				return TRUE;

			})
			->addAfterCheck('excludingVat', function(float $amountSubsidy, \PropertyList $l): bool {

				$l->skipIfNotBuilt('amountExcludingVat');

				return ($amountSubsidy <= $this['amountExcludingVat']);

			});

	}

}
?>
