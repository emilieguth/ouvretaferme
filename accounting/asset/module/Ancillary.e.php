<?php
namespace asset;

class Ancillary extends AncillaryElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Une affectation s'écrit sur un exercice ouvert (B5-5), dans la population du résultat de l'activité
	 * annexe et derrière sa porte (B5-10), pour une fiche qui dote sur cet exercice. Un exercice clos est
	 * figé : l'écran n'y offre plus le geste, et une requête directe sur la page est refusée ici sans
	 * message.
	 */
	public function acceptWrite(): bool {

		$this->expects(['asset', 'financialYear']);

		return (
			$this['financialYear']->acceptAdd() and
			$this['financialYear']->acceptAncillaryResult() and
			$this['asset']->acceptAncillary($this['financialYear'])
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('incomeCategory')
			/**
			 * Une catégorie sans compte rangé sur l'exercice n'a pas de résultat où porter la part, sauf celle
			 * que la fiche porte déjà, qui se garde même quand ses comptes ont disparu (CL-07).
			 */
			->addAfterCheck('declared', function(?string $incomeCategory): bool {

				$eAncillaryExisting = AncillaryLib::getByAsset($this['asset'], $this['financialYear']);

				return array_key_exists($incomeCategory, AncillaryLib::getCategories($this['financialYear'], $eAncillaryExisting));

			});

	}

}
?>
