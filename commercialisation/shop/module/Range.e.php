<?php
namespace shop;

class Range extends RangeElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'catalog' => ['name', 'offers'],
			'shop' => ['structure', 'shared'],
		];

	}

	/**
	 * Qui gère la structure du catalogue, quand elle participe à la boutique (décidé le 2026-12-07). Qui tient la boutique
	 * modifie et retire l'association d'un producteur (`canWrite()`), il ne la crée pas à sa place.
	 */
	public function canCreate(): bool {

		$this->expects(['shop', 'structure']);

		return (
			$this['structure']->canManage() and
			$this['shop']->canShareRead($this['structure'])
		);

	}

	public function canRead(): bool {

		$this->expects(['shop', 'structure']);

		return (
			$this['shop']['structure']->canManage() or
			$this['structure']->canManage()
		);

	}

	public function canWrite(): bool {

		$this->expects(['shop', 'structure']);

		return (
			$this['shop']['structure']->canManage() or
			$this['structure']->canManage()
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('catalog')
			->replaceCheck(function(\catalog\Catalog $eCatalog): bool {

				$this->expects(['cCatalog']);

				return (
					$eCatalog->notEmpty() and
					$this['cCatalog']->offsetExists($eCatalog['id'])
				);

			});

		$l->property('department')
			->replaceCheck(function(Department $eDepartment): bool {

				$this->expects(['shop']);

				return (
					$eDepartment->empty() or
					Department::model()
						->whereShop($this['shop'])
						->exists($eDepartment)
				);

			});

		$l->property('datesList')
			->replaceCheck(function(mixed $list) {

				$this->expects(['cDateAvailable']);

				$cDateAvaible = $this['cDateAvailable'];
				$cDate = new \Collection();

				foreach((array)$list as $date) {

					if($cDateAvaible->offsetExists($date) === FALSE) {
						return FALSE;
					}

					$cDate[] = $cDateAvaible[$date];

				}

				$this['cDate'] = $cDate;

				return TRUE;

			});

	}

}
?>