<?php
namespace asset;

class Allocation extends AllocationElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Un rattachement se supprime jusqu'à la dotation suivante de la subvention. La part du passé
	 * qu'il hérite à sa création n'est qu'une répartition de reprises déjà écrites, mais une dotation
	 * inscrite ensuite a été calculée au rythme du bien rattaché : le lien supprimé, plus rien
	 * n'expliquerait cette écriture. Une dotation de la même seconde compte, faute de pouvoir dire
	 * laquelle est venue d'abord. Une affectation soldée par la sortie de son bien ne se supprime plus : la part
	 * qu'elle porte a été rapportée, et n'est plus à affecter.
	 */
	public function acceptDelete(): bool {

		$this->expects(['grant', 'createdAt']);

		return (
			$this->isSettled() === FALSE and
			Amortization::model()
				->whereAsset($this['grant'])
				->whereCreatedAt('>=', $this['createdAt'])
				->exists() === FALSE
		);

	}

	/** La sortie du bien a repris tout ce que l'affectation portait. */
	public function isSettled(): bool {

		$this->expects(['amount', 'amountRecovered', 'asset' => ['status']]);

		return (
			$this['asset']->isDisposed() and
			AllocationLib::getBalance($this) <= 0
		);

	}

	public static function getSelection(): array {

		return parent::getSelection() + [
			'grant' => AssetElement::getSelection(),
			'asset' => AssetElement::getSelection(),
		];

	}

	public static function properties(\PropertyList $l): void {

		$l->property('grant')
			/**
			 * Le côté gauche du lien est une subvention, le côté droit ne l'est pas. Sans ces deux
			 * contrôles, rien n'empêcherait d'affecter une subvention à une autre subvention, ou un
			 * bien à un bien — la quote-part se calculerait alors sur des grandeurs qui n'ont pas le
			 * sens attendu.
			 */
			->replaceCheck(function(?Asset &$eGrant): bool {

				if($eGrant === NULL or $eGrant->empty()) {
					return FALSE;
				}

				// Le build ne convertit l'identifiant qu'en élément minimal : les propriétés dont les
				// contrôles ont besoin ne sont pas là. On le remplace par la fiche complète, dont le
				// contrôle du montant se sert ensuite.
				$eGrant = AssetLib::getById($eGrant['id']);

				if($eGrant->empty() or $eGrant['isGrant'] === FALSE) {
					return FALSE;
				}

				// Une subvention entièrement reprise n'a plus rien à affecter : le lien serait mort-né.
				return ($eGrant['status'] === Asset::ONGOING);

			});

		$l->property('asset')
			->replaceCheck(function(?Asset &$eAsset): bool {

				if($eAsset === NULL or $eAsset->empty()) {
					return FALSE;
				}

				$eAsset = AssetLib::getById($eAsset['id']);

				if($eAsset->empty() or $eAsset['isGrant'] === TRUE) {
					return FALSE;
				}

				// Un bien sorti du patrimoine ne dote plus, et un bien entièrement amorti ferait reprendre toute la
				// subvention à la première clôture : elle garde alors la durée de sa fiche.
				if($eAsset['status'] !== Asset::ONGOING) {
					return FALSE;
				}

				return ($eAsset->isAmortizable() and $eAsset['economicMode'] !== Asset::WITHOUT);

			});

		$l->property('amount')
			/**
			 * Deux plafonds, et ils ne disent pas la même chose. Une subvention ne peut pas affecter
			 * plus qu'elle ne vaut, toutes affectations confondues : c'est la contrainte de la
			 * subvention. Et elle ne peut pas financer un bien au-delà de son coût d'acquisition :
			 * c'est la contrainte du bien, celle qui borne le taux de subventionnement à 100 %.
			 */
			->addAfterCheck('remaining', function(?float $amount, \PropertyList $l): bool {

				if($amount === NULL or $amount <= 0) {
					return FALSE;
				}

				if($l->isBuilt('grant') === FALSE or $l->isBuilt('asset') === FALSE) {
					return TRUE;
				}

				$eGrant = $this['grant'];
				$eAsset = $this['asset'];

				if(round($amount, 2) > round(AssetLib::getAmortizableBase($eAsset, 'economic'), 2)) {
					return FALSE;
				}

				// L'affectation en cours de modification ne se compte pas contre elle-même.
				$allocated = AllocationLib::getAllocatedAmount($eGrant, $this);

				return (round($allocated + $amount, 2) <= round((float)$eGrant['value'], 2));

			});

	}

}
?>
