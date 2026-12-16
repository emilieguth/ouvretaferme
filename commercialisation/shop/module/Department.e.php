<?php
namespace shop;

class Department extends DepartmentElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
				'shop' => ShopElement::getSelection(),
			];

	}

	public function canRead(): bool {

		$this->expects(['shop']);

		return $this['shop']->canWrite();

	}

	/**
	 * Écrire un rayon revient à qui écrit sa boutique, comme le lire (`department.p.php`). Le droit se dit ici plutôt
	 * que par le défaut d'`Element`, qui fait suivre l'écriture à la lecture : l'API le juge sous ce nom
	 * (`ModuleApi::validateGesture()`), et une lecture ouverte un jour aux producteurs de la boutique n'ouvrirait pas
	 * l'écriture.
	 */
	public function canWrite(): bool {

		$this->expects(['shop']);

		return $this['shop']->canWrite();

	}

	public function acceptWrite(): bool {

		$this->expects(['shop']);

		return $this['shop']->acceptWrite();

	}

	/**
	 * Un rayon regroupe les producteurs d'un étal commun : il n'a pas de sens sur une boutique
	 * personnelle, et c'est l'état de la boutique qui le dit, pas les droits du demandeur. Seule la
	 * création est gardée : le rayon égaré que porte la base (298, sur une boutique jamais partagée)
	 * reste donc lisible, modifiable et supprimable.
	 */
	public function acceptCreate(): bool {

		$this->expects(['shop' => ['shared']]);

		return (
			$this['shop']->isShared() and
			$this->acceptWrite()
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('icon')
			->replaceCheck(function(?string $icon) {

				return (
					$icon == NULL or
					in_array($icon, \product\Category::getIcons())
				);

			});

	}

}
?>