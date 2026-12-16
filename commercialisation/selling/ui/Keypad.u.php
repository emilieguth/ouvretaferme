<?php
namespace selling;

/**
 * Le pavé de saisie d'un article, sur celui du socle (`\main\KeypadUi`) : ses cases, le libellé au-dessus de la valeur,
 * et ses touches. L'étal le pose dans la
 * feuille d'une ligne du bon (`StallUi`), la vente dans la feuille de la saisie rapide d'un article (`getSheet()`), et
 * le panneau « Modifier un article » en prend les cases sans les touches (`ItemUi::update()`).
 *
 * Les cases portent les champs de `ItemUi::p()`, par les mêmes describers et sous les mêmes noms : indexés par le produit
 * à l'étal, par l'article dans la saisie rapide, sans index dans le panneau. `Item` y fait le calcul, et `SellingKeypad`
 * (keypad.js) la saisie.
 */
class KeypadUi {

	public function __construct() {

		new \main\KeypadUi();

		\Asset::css('selling', 'item.css');
		\Asset::css('selling', 'keypad.css');
		\Asset::js('product', 'priceInput.js');
		\Asset::js('selling', 'item.js');
		\Asset::js('selling', 'keypad.js');

	}

	/**
	 * La feuille de la saisie rapide d'un article de la vente, que `SellingItemKeypad.open()` ouvre depuis une cellule de
	 * la liste des articles, sur le champ de la cellule. Elle porte son propre formulaire, qui écrit l'article comme la
	 * saisie au marché : OK le poste, la croix, le voile et Échap la referment sans rien poster. Elle ne supprime pas
	 * l'article, qui se supprime depuis la liste.
	 */
	public function getSheet(Sale $eSale, Item $eItem, array $priceSteps): string {

		$eItem->expects(['id', 'name', 'product', 'unit', 'unitPrice', 'number', 'price', 'locked', 'vatRate']);

		$id = $eItem['id'];

		$form = new \util\FormUi();

		$h = '<div class="util-sheet util-sheet-modal-sm-up" id="item-keypad-'.$id.'" onrender="SellingItemKeypad.init(this)" hidden>';
			$h .= '<div class="util-sheet-scrim" onclick="SellingItemKeypad.close()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					if($eItem['product']->notEmpty()) {
						$h .= '<span class="selling-keypad-vignette">'.\product\ProductUi::getVignette($eItem['product'], '2.25rem').'</span>';
					}
					$h .= '<div class="selling-keypad-title"><h3 class="text-break">'.encode($eItem['name']).'</h3></div>';
					$h .= '<a class="util-sheet-close" onclick="SellingItemKeypad.close()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset">';

					$h .= $form->openAjax('/selling/item:doUpdateMerchant', $this->getWriteAttributes($eSale, $eItem, $priceSteps));

						$h .= $form->hidden('id', $eSale);
						$h .= $form->hidden('type['.$id.']', 'standalone');

						$h .= $this->getWrite($form, $eSale, $eItem, $id, 'SellingItemKeypad', priceSteps: $priceSteps);

					$h .= $form->close();

				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le conteneur du pavé d'un article, que `Item.recalculateLock()` et `SellingKeypad` lisent : la feuille de la saisie
	 * rapide en fait son formulaire (`getSheet()`), la saisie de la vente dans le champ un bloc sans formulaire
	 * (`SaleIntentionUi::getPad()`).
	 */
	public function getWriteAttributes(Sale $eSale, Item $eItem, array $priceSteps = []): array {

		// Une valeur au poids se saisit par défaut au montant quand la structure le demande (marketSaleDefaultDecimal),
		// comme dans la saisie au marché
		$numberDefault = match($eSale['structure']->conf(Configuration::class)['marketSaleDefaultDecimal']) {
			Configuration::NUMBER => '1',
			Configuration::PRICE => (($eItem['unit']->notEmpty() and $eItem['unit']['approximate']) ? '0' : '1')
		};

		return [
			'class' => 'item-write util-keypad',
			'data-number-default' => $numberDefault,
			'data-unit-price' => $eItem['unitPriceInitial'] ?? $eItem['unitPrice'],
			'data-price-steps' => $priceSteps ? json_encode($priceSteps) : NULL,
		];

	}

	/**
	 * Ce que le conteneur du pavé porte : le cadenas de l'article, les cases, le colisage pour une vente professionnelle,
	 * et les touches.
	 */
	public function getWrite(\util\FormUi $form, Sale $eSale, Item $eItem, int $id, string $handler, bool $showDiscountLink = FALSE, array $priceSteps = []): string {

		$h = $form->hidden('locked['.$id.']', ItemUi::getLocked($eItem));
		$h .= $this->getFields($form, $eSale, $eItem, $id, $handler, withPackaging: $eSale->isPro(), showDiscountLink: $showDiscountLink, priceSteps: $priceSteps);
		$h .= $this->getKeys($handler);

		return $h;

	}

	/**
	 * Les cases du pavé, sur trois rangs, le libellé au-dessus de la valeur : Vendu et le colisage d'une vente
	 * professionnelle, le prix unitaire et le prix remisé, le montant. Les rangs ne changent pas d'un article à l'autre,
	 * les touches dessous non plus : le colisage absent laisse à sa place le bouton qui le pose. Sans colisage, Vendu
	 * prend le rang entier (`util-keypad-field-wide`), comme le montant.
	 *
	 * `$id` indexe les noms, NULL dans le panneau. `$handler` est la classe de keypad.js qui reçoit les gestes du pavé.
	 * `$showDiscountLink` montre le bouton qui déplie le prix remisé, là où le pavé n'a pas de touche Remise.
	 * `$priceSteps` pose sous les prix le rang des paliers de remise sur volume, que la saisie allume.
	 * `$requiredUnitPrice` rend le prix unitaire obligatoire seul, quand `$required` ne l'est pas : la gamme d'une caisse.
	 */
	public function getFields(\util\FormUi $form, Sale $eSale, Item $eItem, ?int $id, string $handler, bool $required = FALSE, bool $withPackaging = FALSE, bool $withPrice = TRUE, bool $showDiscountLink = FALSE, array $priceSteps = [], bool $requiredUnitPrice = FALSE): string {

		$name = fn(string $property) => ($id === NULL) ? $property : $property.'['.$id.']';
		$star = $required ? '*' : '';
		$starUnitPrice = ($required or $requiredUnitPrice) ? '*' : '';

		$h = '<div class="util-keypad-fields">';

			// La quantité d'un article de la caisse, avant ses ventes, est celle qu'on prévoit d'apporter. Caisse ouverte, ses
			// ventes la font (`ItemLib::preparePricing()` la remet à zéro)
			$h .= \main\KeypadUi::getField(
				($eSale->isMarket() and ($eSale['preparationStatus'] ?? NULL) !== Sale::SELLING) ? s("Quantité prévue") : s("Vendu"),
				$form->dynamicField($eItem, $name('number').$star, function(\PropertyDescriber $d) {
					self::applyKeypad($d, Item::NUMBER);
					$d->unit = NULL;
					$d->append = fn(\util\FormUi $form, Item $e) => '<span class="util-keypad-unit">'.ItemUi::getNumberUnit($e).'</span>';
				}),
				$withPackaging ? 'item-write-field' : 'util-keypad-field-wide',
				['data-wrapper' => $name('number')]
			);

			if($withPackaging) {
				$h .= $this->getPackagingField($form, $eItem, $name('packaging'), $handler);
			}

			$h .= \main\KeypadUi::getField(
				s("Prix unitaire"),
				$form->dynamicField($eItem, $name('unitPrice').$starUnitPrice, function(\PropertyDescriber $d) use($name) {
					self::applyKeypad($d, Item::UNIT_PRICE);
					$d->unit = NULL;
					$d->append = fn(\util\FormUi $form, Item $e) => '<span class="util-keypad-unit">'.ItemUi::getUnitPriceUnit($e).'</span>';
					// Le prix remisé a sa propre case : le prix unitaire ne garde de ce qui le suit dans la liste que sa base
					$d->after = function(\util\FormUi $form, Item $e) use($name) {

						if($e->isUnitPriceIncluding() === FALSE) {
							return '';
						}

						return new \product\PriceUi()->getIncludingInfo($e['unitPriceInitial'] ?? $e['unitPrice'], 'util-keypad-info').$form->hidden($name('unitPriceInput'), \product\Configuration::INCLUDING);

					};
				}),
				// Le prix remisé tapé remplace le prix unitaire, qui passe au gris, barré (`SellingKeypad.refreshForm()`)
				'selling-keypad-price'.(($eItem['unitPriceInitial'] ?? NULL) !== NULL ? ' util-keypad-field-replaced' : ''),
				['data-wrapper' => $name('unitPrice')]
			);

			$h .= $this->getDiscountField($form, $eItem, $name('unitPriceDiscount'), $id ?? $eItem['id'], $showDiscountLink);

			if($priceSteps) {
				$h .= $this->getSteps($eItem, $priceSteps);
			}

			if($withPrice) {

				$h .= \main\KeypadUi::getField(
					s("Montant"),
					$form->dynamicField($eItem, $name('price').$star, function(\PropertyDescriber $d) use($eSale) {
						self::applyKeypad($d, Item::PRICE);
						$d->unit = NULL;
						// Le montant est dans la base de la vente, même sous un prix unitaire toutes taxes comprises
						$unit = s("€ {taxes}", ['taxes' => $eSale->getTaxes()]);
						$d->append = fn() => '<span class="util-keypad-unit">'.$unit.'</span>';
					}),
					'util-keypad-field-wide',
					['data-wrapper' => $name('price')]
				);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un champ de `ItemUi::p()` dans sa case du pavé (`\main\KeypadUi::applyInput()`), avec le cadenas de l'article. Le
	 * colisage, que le calcul ne déduit jamais, n'a pas de cadenas (`$property` à NULL).
	 */
	protected static function applyKeypad(\PropertyDescriber $d, ?string $property): void {

		\main\KeypadUi::applyInput($d, ($property === NULL) ? NULL : fn(\util\FormUi $form, Item $e) => ItemUi::getLock($e, $property, 'util-keypad-lock'));

	}

	/**
	 * Le colisage d'une vente professionnelle, à côté de Vendu : sa case, que sa croix retire, ou le bouton qui la pose,
	 * comme dans la saisie au marché (`MerchantUi`). Retiré, l'article se compte dans l'unité du produit
	 * (`SellingKeypad.packaging()`). `Item.addPackaging()` et `Item.removePackaging()` échangent la case et le bouton, et
	 * les deux unités de Vendu.
	 */
	protected function getPackagingField(\util\FormUi $form, Item $eItem, string $name, string $handler): string {

		$h = \main\KeypadUi::getField(
			s("Colisage"),
			'<a class="util-keypad-toggle util-keypad-erase" tabindex="0" onclick="'.$handler.'.packaging(this)" data-confirm="'.s("Supprimer les colisages et saisir directement une quantité ?").'">'.\Asset::icon('x-circle').'</a>'.
			$form->dynamicField($eItem, $name, function(\PropertyDescriber $d) {
				self::applyKeypad($d, NULL);
				$d->append = fn(\util\FormUi $form, Item $e) => '<span class="util-keypad-unit">'.\product\UnitUi::getSingular($e['unit']->empty() ? 'empty' : $e['unit'], short: $e['unitShort'] ?? FALSE).'</span>';
			}),
			'item-write-packaging-field'.($eItem['packaging'] ? '' : ' hide'),
			['data-wrapper' => $name]
		);

		$h .= '<a class="btn btn-dashed item-write-packaging-link'.($eItem['packaging'] ? ' hide' : '').'" tabindex="0" onclick="'.$handler.'.packaging(this)">'.\Asset::icon('plus-lg').' '.s("Colisage").'</a>';

		return $h;

	}

	/**
	 * Le prix remisé, que `ItemUi::p('unitPrice')` pose replié sous le prix unitaire : même nom, même saisie, même base de
	 * prix. Vide, l'article n'a pas de remise, et `Item.recalculateLock()` prend le prix unitaire.
	 *
	 * Sa case et le bouton qui la déplie sont ceux que `PriceInitial` replie et déplie : la touche Remise passe par le
	 * bouton (`SellingKeypad.discount()`), la croix de la case la retire, et les paliers de remise sur volume comme le
	 * prix d'un catalogue passent par les mêmes fonctions. Le bouton ne se montre que là où le pavé n'a pas de touche
	 * (`$showLink`), à la place de la case ; caché, il garde l'état de la case (`data-visible`) et l'origine de la baisse,
	 * que `PriceInitial.markOrigin()` y écrit, et aussi dans le libellé de la case.
	 */
	protected function getDiscountField(\util\FormUi $form, Item $eItem, string $name, int $reference, bool $showLink): string {

		$unitPriceDiscount = ($eItem['unitPriceInitial'] ?? NULL) !== NULL ? $eItem['unitPrice'] : NULL;
		$hasDiscount = ($unitPriceDiscount !== NULL);

		// Un prix unitaire verrouillé, que le calcul écrit, ne prend pas de remise (`Item.setLock()`)
		$locked = (ItemUi::getLockedShown($eItem) === Item::UNIT_PRICE);
		$disabled = $locked ? ' disabled' : '';

		$h = new \product\PriceUi()->getDiscountLink($reference, hasDiscountPrice: $hasDiscount, attributes: $showLink ? ['class' => 'btn btn-dashed'.$disabled, 'tabindex' => $locked ? '-1' : '0'] : ['class' => 'hide'.$disabled],fromSteps: $eItem['priceStepApplied']);

		$h .= '<div class="util-keypad-field item-write-field'.($hasDiscount ? '' : ' hide').'" data-wrapper="'.$name.'" data-price-discount="field" data-price-discount-reference="'.$reference.'">';

			$h .= '<span class="util-keypad-label selling-keypad-discount" data-price-discount-label="1" data-price-discount-reference="'.$reference.'" '.attr('data-label-discount', s("Prix remisé")).' '.attr('data-label-steps', s("Remise sur volume")).'>'.($eItem['priceStepApplied'] ? s("Remise sur volume") : s("Prix remisé")).'</span>';
			$h .= new \product\PriceUi()->getDiscountTrashAddon($reference, 'Item.recalculateDiscount(this);', icon: 'x-circle', attributes: ['class' => 'util-keypad-toggle', 'tabindex' => '0']);

			$h .= $form->inputGroup(
				$form->number($name, ItemUi::getUnitPriceDisplayed($eItem, $unitPriceDiscount) ?? '', [
					'class' => 'util-keypad-input',
					'step' => 0.0001,
					'placeholder' => s("Aucun"),
					'onclick' => 'this.select()',
					'oninput' => 'Item.recalculateLock(this)'
				] + ItemUi::getUnitPriceAttributes($eItem)).
				'<span class="util-keypad-unit">'.ItemUi::getUnitPriceUnit($eItem).'</span>',
				['class' => 'util-keypad-group', 'data-price-discount-reference' => $reference]
			);

			if($eItem->isUnitPriceIncluding()) {
				$h .= new \product\PriceUi()->getIncludingInfo($unitPriceDiscount, 'util-keypad-info');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le rang des paliers de remise sur volume, sous les prix : la pastille du palier atteint s'allume, les autres
	 * restent éteintes (`SellingKeypad.markSteps()`). Un prix saisi toutes taxes comprises montre ses paliers au même taux.
	 */
	protected function getSteps(Item $eItem, array $priceSteps): string {

		$displayed = fn(?float $price): ?float => ItemUi::getUnitPriceDisplayed($eItem, $price);
		$steps = array_map(fn(array $step) => ['price' => $displayed((float)$step['price'])] + $step, $priceSteps);

		return \product\ProductUi::getVolumes(
			$steps,
			$eItem['unit'],
			$eItem['packaging'],
			appliedPrice: ($eItem['number'] === NULL) ? NULL : $displayed($eItem->getPriceStepsUnitPrice($eItem['number']))
		);

	}

	/**
	 * Les touches du pavé du socle (`\main\KeypadUi::getKeys()`), où la quatrième colonne est Remise : elle ouvre le
	 * prix remisé et y passe (`SellingKeypad.pressSide()`). Le colisage ne passe pas par elles, mais par sa case
	 * (`getPackagingField()`).
	 */
	public function getKeys(string $handler, ?string $id = NULL): string {
		return new \main\KeypadUi()->getKeys($handler, ['discount' => s("Remise")], $id);
	}

}
?>
