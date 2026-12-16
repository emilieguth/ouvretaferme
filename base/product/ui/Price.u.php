<?php
namespace product;

class PriceUi {

	public function __construct() {

		\Asset::css('product', 'priceInitial.css');
		\Asset::js('product', 'priceInitial.js');
		\Asset::js('product', 'priceInput.js');

	}

	/**
	 * Le champ d'un prix enregistré hors taxes. Avec `$includingVatRate`, il se saisit toutes taxes comprises :
	 * il porte le prix converti à ce taux, poste sa base dans `$nameInput` (`product\Configuration::propertyPriceInput()`)
	 * et dit dessous le prix hors taxes enregistré. `$nameInput` est NULL pour un prix remisé, dont le prix de
	 * base, toujours dans le même formulaire, poste déjà la base.
	 */
	public function getInput(\util\FormUi $form, string $name, ?float $price, ?float $includingVatRate, ?string $nameInput, array $attributes, string $addons): string {

		if($includingVatRate === NULL) {
			return $form->inputGroup($form->number($name, $price ?? '', $attributes).$addons);
		}

		$priceIncludingVat = ($price === NULL) ? NULL : including_from_excluding_price($price, $includingVatRate);

		$h = $form->inputGroup($form->number($name, $priceIncludingVat ?? '', $attributes + $this->getIncludingAttributes($includingVatRate)).$addons);
		$h .= $this->getIncludingInfo($price);

		if($nameInput !== NULL) {
			$h .= $form->hidden($nameInput, Configuration::INCLUDING);
		}

		return $h;

	}

	/**
	 * Les attributs d'un champ de prix pro saisi toutes taxes comprises : le taux qui le convertira à
	 * l'enregistrement, que `ProductPriceInput` lit pour tenir `getIncludingInfo()` à jour.
	 */
	public function getIncludingAttributes(float $vatRate): array {

		return [
			'data-price-input-rate' => $vatRate,
		];

	}

	/**
	 * Le prix hors taxes qu'enregistrera un champ saisi toutes taxes comprises, placé juste après son
	 * groupe de saisie. Caché tant que le champ est vide.
	 */
	public function getIncludingInfo(?float $priceExcludingVat, string $class = ''): string {

		$value = '<span data-price-input-value>'.(($priceExcludingVat === NULL) ? '' : \util\TextUi::money($priceExcludingVat)).'</span>';

		return '<div class="form-info '.$class.' '.(($priceExcludingVat === NULL) ? 'hide' : '').'" data-price-input-info>'.s("soit {value} HT", ['value' => $value]).'</div>';

	}

	public function getDiscountAction(string|int $identifier, bool $hasDiscountPrice, ?string $onHide = null, array $attributes = [], bool $fromSteps = FALSE): string {

		return \util\FormUi::getFieldAction(
			$this->getDiscountLink($identifier, $hasDiscountPrice, $onHide, $attributes, $fromSteps)
		);

	}

	/**
	 * `$fromSteps` dit que la baisse affichée vient d'un palier de remise sur volume et non d'une remise
	 * saisie : le bouton la nomme. Au premier rendu le serveur seul le sait, ensuite ce sont les
	 * deux moteurs javascript qui entretiennent l'étiquette (`PriceInitial.markOrigin()`).
	 */
	public function getDiscountLink(string|int $identifier, bool $hasDiscountPrice, ?string $onHide = null, array $attributes = [], bool $fromSteps = FALSE): string {

		$labelFolded = \Asset::icon('tags').' '.s("Remiser");
		$labelDiscount = \Asset::icon('tags').' '.s("Prix remisé");
		$labelSteps = \Asset::icon('graph-down-arrow').' '.s("Remise sur volume");

		if($hasDiscountPrice) {
			$placeholder = $labelFolded;
			$label = $fromSteps ? $labelSteps : $labelDiscount;
		} else {
			$placeholder = $labelDiscount;
			$label = $labelFolded;
		}

		$attributes += [
			'class' => 'btn btn-xs btn-outline-primary',
			'onclick' => 'PriceInitial.switch(this'.($onHide ? ', '.$onHide : '').');',
			'data-visible' => $hasDiscountPrice ? '1' : '0',
			'data-price-discount-reference' => $identifier,
			'data-price-discount' => 'link',
			'data-placeholder' => $placeholder,
			'data-label-folded' => $labelFolded,
			'data-label-discount' => $labelDiscount,
			'data-label-steps' => $labelSteps,
		];

		return '<a '.attrs($attributes).'>'.$label.'</a>';

	}

	/**
	 * Le bouton qui retire la remise. `$icon` change son icône, `$attributes` ajoute ses attributs, et un attribut
	 * du même nom que l'un de ceux de la croix, `onclick` par exemple, le remplace.
	 */
	public function getDiscountTrashAddon(string|int $identifier, ?string $onHide = '', string $icon = 'trash', array $attributes = []): string {

		$attributes += [
			'onclick' => 'PriceInitial.hide(\''.$identifier.'\', PriceInitial.getContainer(this, \''.$identifier.'\')); '.$onHide,
			'data-price-discount-reference' => $identifier,
			'data-price-discount' => 'trash',
		];

		return '<a '.attrs($attributes).'>'.\Asset::icon($icon).'</a>';

	}

	public function priceWithoutDiscount(string|float $price, string $unit = '', bool $isSmall = TRUE): string {

		$displayedPrice = is_float($price) ? \util\TextUi::money($price) : $price;

		$h = '<div>';
			$h .= '<span class="util-strikethrough '.($isSmall ? 'font-sm' : '').'">';
				$h .= $displayedPrice.$unit;
			$h .= '</span>';
		$h .= '</div>';

		return $h;
	}
}
?>
