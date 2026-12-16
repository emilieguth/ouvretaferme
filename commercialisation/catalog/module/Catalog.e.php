<?php
namespace catalog;

class Catalog extends CatalogElement {

	public function acceptCreate(): bool {
		return $this['structure']['isLegal'];
	}

	public function canRead(): bool {

		$this->expects(['structure']);

		if($this['structure']->canSelling()) {
			return TRUE;
		}

		// Catalogue inclus dans les boutiques partagées
		return \shop\RangeLib::getOnlineCatalogs()->contains(fn($e) => $e->is($this));

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function getAvailability(): string {

		if($this->empty()) {
			return Catalog::CUSTOM;
		} else {
			return $this['availability'];
		}

	}

	public function acceptDuplicate(): bool {

		return ($this['status'] === Catalog::ACTIVE);

	}

	public function validateShop(\shop\Shop $eShop): self {

		$eShop->expects(['shared']);

		if(
			$this->empty() or
			$eShop['shared'] === FALSE
		) {
			return $this->validate('canRead');
		} else {

			if(\shop\RangeLib::hasCatalog($eShop, $this)) {
				return $this;
			} else {
				throw new \NotAllowedAction();
			}

		}

	}

	public static function properties(\PropertyList $l): void {

		$l->property('name')
			->replaceCheck(function(?string $name): bool {
				return ($name !== NULL and Catalog::model()->check('name', $name));
			})
			->addAfterCheck('comma', function(?string $name): bool {
				return (
					$name === NULL or
					str_contains($name, ',') === FALSE
				);
			});

	}

}
?>