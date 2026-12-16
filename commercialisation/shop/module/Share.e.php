<?php
namespace shop;

class Share extends ShareElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'shop' => ShopElement::getSelection(),
			'structure' => \structure\StructureElement::getSelection()
		];

	}

	public function isSelf(): bool {

		$this->expects(['structure']);

		return $this['structure']->canManage();

	}

	public function canRead(): bool {

		$this->expects(['shop']);
		return $this['shop']->canWrite();

	}

	public function canWrite(): bool {

		$this->expects(['structure', 'shop']);

		return (
			$this['shop']->canWrite() or // Administrateur de la boutique
			$this->isSelf()
		);

	}

	public function acceptWrite(): bool {

		$this->expects(['shop']);

		return $this['shop']->acceptWrite();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('paymentMethod')
			->replaceCheck(function(\payment\Method $eMethod): bool {

				if($eMethod->empty()) {
					return TRUE;
				}

				$this->expects(['structure']);

				$cMethod = \payment\MethodLib::getDefaultForShop($this['structure']);

				return $cMethod->offsetExists($eMethod['id']);

			});

	}

}
?>
