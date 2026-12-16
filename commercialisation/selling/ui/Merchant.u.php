<?php
namespace selling;

class MerchantUi {

	public function __construct() {

		\Asset::css('selling', 'merchant.css');
		\Asset::js('product', 'priceInput.js');
		\Asset::js('selling', 'merchant.js');

	}


	/**
	 * `$priceSteps` porte les paliers de remise sur volume de la ligne, quand elle en a.
	 *
	 * Ils arrivent en argument plutôt que d'être lus sur l'article : la caisse du marché
	 * (`Market.u.php:869`) construit sa ligne à la main sans produit, elle n'a donc rien à en dire.
	 * Limite connue, laissée hors du lot L3 : transmettre le produit à cette ligne changerait ce
	 * qu'elle porte pour toutes les ventes de marché, sur l'écran où l'argent change de mains.
	 */
	public function get(string $url, Sale $eSale, Item $eItem, bool $showDelete = TRUE, array $priceSteps = []) {

		$eItem->expects(['id', 'name', 'unit', 'unitPrice', 'number', 'price', 'locked']);

		$fromSteps = $eItem['priceStepApplied'];

		$template = $eSale->isMarketDeviceTemplate();

		// Un prix unitaire saisi toutes taxes comprises s'affiche au taux de la ligne, et ses paliers avec lui. Le montant
		// est alors tenu et calculé au serveur, comme dans le formulaire de la ligne (`ItemUi::getLocked()`). La caisse
		// n'est pas concernée : son pavé ne poste pas la base de saisie à `/selling/market:doUpdateSale`, et la vente de
		// caisse s'écarte avant le prédicat, qui lit les taxes de la vente.
		$including = (
			$template === FALSE and
			$eSale->isMarketSale() === FALSE and
			$eSale->isUnitPriceIncluding()
		);

		$unitPriceDisplayed = fn(?float $unitPrice): ?float => $including ? $eItem->calcUnitPriceIncludingVat($unitPrice) : $unitPrice;

		if($including) {
			$priceSteps = array_map(fn(array $step) => ['price' => $unitPriceDisplayed((float)$step['price'])] + $step, $priceSteps);
		}

		$unitPriceAttributes = ['step' => 0.0001] + ($including ? new \product\PriceUi()->getIncludingAttributes($eItem['vatRate']) : []);
		$unitPriceUnit = '€ '.($including ? s("TTC").' ' : '').\product\UnitUi::getBy($eItem['unit'], short: TRUE);

		$actions = function(string $type) {

			$h = '<div class="merchant-lock hide">'.\Asset::icon('lock-fill').'</div>';
			$h .= '<div class="merchant-erase hide">';
				$h .= '<a '.attr('onclick', "Merchant.keyboardDelete('".$type."')").'>'.\Asset::icon('eraser-fill', ['style' => 'transform: scaleX(-1);']).'</a>';
			$h .= '</div>';

			return $h;

		};

		// Deux décimales au moins, et toutes celles que la valeur porte au-delà
		$precision = fn(float $value): int => max(2, strlen(substr(strrchr((string)$value, '.'), 1)));

		$format = fn($property, $value, $defaultPrecision = 2) => match($defaultPrecision) {
			0 => ($value or $property === Item::UNIT_PRICE) ? \util\TextUi::number($value ?: 0, NULL) : '-',
			2, 4 => ($value or $property === Item::UNIT_PRICE) ? \util\TextUi::number($value ?: 0, $precision((float)$value)) : '-,--'
		};

		// Un champ numérique affiche sa valeur telle qu'elle est écrite : un prix y garde ses deux décimales, comme sur le pavé
		$formatInput = fn(?float $value): ?string => ($value === NULL) ? NULL : number_format($value, $precision($value), '.', '');

		$unitInteger = match($eSale['structure']->conf(Configuration::class)['marketSaleDefaultDecimal']) {
			Configuration::NUMBER => '1',
			Configuration::PRICE => (($eItem['unit']->notEmpty() and $eItem['unit']['approximate']) ? '0' : '1')
		};

		$merchantNegative = (
			$eItem['unitPrice'] < 0 or
			$eItem['number'] < 0 or
			$eItem['packaging'] < 0
		);
		$merchantStyle = $merchantNegative ? 'merchant-switch-keyboard' : 'merchant-switch-touch';

		// Le prix de base est celui d'avant réduction quand la ligne en porte une : c'est lui que les
		// paliers font descendre, et lui qu'ils rendent quand la quantité redescend.
		$priceStepsBase = $unitPriceDisplayed(($eItem['unitPriceInitial'] === NULL) ? $eItem['unitPrice'] : $eItem['unitPriceInitial']);

		$h = '<div id="merchant-'.$eItem['id'].'" class="merchant hide '.$merchantStyle.'" data-number-default="'.$unitInteger.'" data-item="'.$eItem['id'].'"';
			if($priceSteps) {
				$h .= ' data-price-steps="'.encode(json_encode($priceSteps)).'" data-price-steps-base="'.$priceStepsBase.'"';
			}
		$h .= '>';
			$h .= '<div class="merchant-background" onclick="Merchant.hide()"></div>';
			$h .= '<div class="merchant-content">';

				$form = new \util\FormUi();

				$h .= '<div class="merchant-item">';

					$h .= $form->openAjax($url);

						// Le pavé de l'appareil ne porte pas d'id : un envoi que sa caisse n'intercepterait pas serait refusé
						if($template === FALSE) {
							$h .= $form->hidden('id', $eSale['id']);
						}
						// Le total affiché part avec la quantité : une caisse en ligne ne l'écrit qu'à lui (MarketLib::updateSaleItems())
						if(
							$template === FALSE and
							$eSale->isMarketSale()
						) {
							$h .= $form->hidden('total', (int)round(($eSale['priceIncludingVat'] ?? 0.0) * 100));
						}
						$h .= $form->hidden('type['.$eItem['id'].']', ($eSale->isMarketSale() === FALSE or $eItem['number'] !== NULL) ? 'standalone' : 'parent');
						$h .= $form->hidden('locked['.$eItem['id'].']', $including ? Item::PRICE : $eItem['locked']);

						$h .= '<div class="merchant-title">';
							$h .= '<h2 class="text-break">';
								$h .= encode($eItem['name']);
							$h .= '</h2>';
							$h .= '<a onclick="Merchant.hide()" class="merchant-close">'.\Asset::icon('x-lg').'</a>';
						$h .= '</div>';

						$h .= '<div class="merchant-lines">';

							$h .= '<div class="merchant-label form-control-label" data-wrapper="number['.$eItem['id'].']">'.s("Vendu").'</div>';
							$h .= '<div class="merchant-option" data-property="'.Item::NUMBER.'">';
								$h .= $actions(Item::NUMBER);
							$h .= '</div>';
							$h .= '<a onclick="Merchant.keyboardToggle(this)" data-property="'.Item::NUMBER.'" class="merchant-field">';
								$h .= $form->number('number['.$eItem['id'].']', $eItem['number'], ['step' => 0.0001]);
								$h .= '<div class="merchant-value" id="merchant-'.$eItem['id'].'-number">';
									$h .= $format(Item::NUMBER, $eItem['number'], ($eItem['packaging'] !== NULL or $eItem['unit']->isInteger()) ? 0 : 2);
								$h .= '</div>';
							$h .= '</a>';
							$h .= '<a onclick="Merchant.keyboardToggle(this.previousSibling)" class="merchant-unit">';
								$unit = \product\UnitUi::getSingular($eItem['unit'], short: TRUE);
								if($eSale->isPro()) {
									$h .= '<span class="merchant-unit-packaging merchant-packaging '.($eItem['packaging'] !== NULL ? '' : 'hide').'">'.s("colis").'</span>';
									$h .= '<span class="merchant-unit-default merchant-packaging '.($eItem['packaging'] !== NULL ? 'hide' : '').'">'.$unit.'</span>';
								} else {
									$h .= $unit;
								}
							$h .= '</a>';

							if($eSale->isPro()) {

								$h .= '<div class="merchant-label form-control-label" data-wrapper="packaging['.$eItem['id'].']">'.s("Colisage").'</div>';
								$h .= '<div class="merchant-option">';
									$h .= '<div class="merchant-lock merchant-packaging '.($eItem['packaging'] !== NULL ? 'hide' : '').'">';
										$h .= '<a '.attr('onclick', "Merchant.packagingToggle()").'>'.\Asset::icon('plus-circle').'</a>';
									$h .= '</div>';
									$h .= '<div class="merchant-erase merchant-packaging '.($eItem['packaging'] !== NULL ? '' : 'hide').'">';
										$h .= '<a '.attr('onclick', "Merchant.packagingToggle()").' data-confirm="'.s("Supprimer les colisages et saisir directement une quantité ?").'">'.\Asset::icon('trash-fill').'</a>';
									$h .= '</div>';
								$h .= '</div>';
								$h .= '<a onclick="Merchant.keyboardToggle(this)" data-property="packaging" class="merchant-field merchant-packaging '.($eItem['packaging'] !== NULL ? '' : 'hide').'">';
									$h .= $form->number('packaging['.$eItem['id'].']', $eItem['packaging'], ['step' => 0.0001]);
									$h .= '<div class="merchant-value" id="merchant-'.$eItem['id'].'-packaging">';
										$h .= $format('packaging', $eItem['packaging'], $eItem['unit']->isInteger() ? 0 : 2);
									$h .= '</div>';
								$h .= '</a>';
								$h .= '<a onclick="Merchant.keyboardToggle(this.previousSibling)" class="merchant-unit merchant-packaging '.($eItem['packaging'] !== NULL ? '' : 'hide').'">';
									$h .= \product\UnitUi::getSingular($eItem['unit'], short: TRUE);
								$h .= '</a>';
								$h .= '<div class="merchant-placeholder merchant-packaging '.($eItem['packaging'] !== NULL ? 'hide' : '').'">';
								$h .= '</div>';

							}

							if($eItem['unitPriceInitial'] !== NULL) {
								$unitPriceDiscountClass = '';
								$hasDiscountPrice = TRUE;
							} else {
								$unitPriceDiscountClass = ' hide';
								$hasDiscountPrice = FALSE;
							}

							$h .= '<div class="merchant-label form-control-label" data-wrapper="unitPrice['.$eItem['id'].']">';
								$h .= s("Prix unitaire").'<br/>';
								$h .= new \product\PriceUi()->getDiscountLink($eItem['id'], hasDiscountPrice: $hasDiscountPrice, onHide: 'function () { Merchant.recalculate(); }', attributes: ['class' => 'badge badge-primary', 'style' => 'margin-top: 0.125rem'], fromSteps: $fromSteps);
							$h .= '</div>';
							$h .= '<div class="merchant-option" data-property="'.Item::UNIT_PRICE.'">';
								$h .= $actions(Item::UNIT_PRICE);
							$h .= '</div>';
							$h .= '<a onclick="Merchant.keyboardToggle(this)" data-property="'.Item::UNIT_PRICE.'" class="merchant-field">';
								$h .= $form->number('unitPrice['.$eItem['id'].']', $formatInput($unitPriceDisplayed($hasDiscountPrice ? $eItem['unitPriceInitial'] : $eItem['unitPrice'])), $unitPriceAttributes);
								$h .= '<div class="merchant-value" id="merchant-'.$eItem['id'].'-unit-price">'.$format(Item::UNIT_PRICE, abs($unitPriceDisplayed($hasDiscountPrice ? $eItem['unitPriceInitial'] : $eItem['unitPrice']) ?? 0.0), 4).'</div>';
							$h .= '</a>';
							$h .= '<a onclick="Merchant.keyboardToggle(this.previousSibling)" class="merchant-unit">';
								$h .= $unitPriceUnit;
							$h .= '</a>';

							if($including) {
								$h .= '<div class="merchant-including" data-property="'.Item::UNIT_PRICE.'">';
									$h .= new \product\PriceUi()->getIncludingInfo($hasDiscountPrice ? $eItem['unitPriceInitial'] : $eItem['unitPrice']);
								$h .= '</div>';
							}

							$h .= '<div class="merchant-label form-control-label'.$unitPriceDiscountClass.'" data-wrapper="unitPriceDiscount['.$eItem['id'].']" data-property="unit-price-discount" data-price-discount="field" data-price-discount-reference="'.$eItem['id'].'"'
								.' data-price-discount-label="1" '.attr('data-label-discount', s("Prix remisé")).' '.attr('data-label-steps', s("Remise sur volume")).'>'
								.($fromSteps ? s("Remise sur volume") : s("Prix remisé"))
								.'</div>';
							$h .= '<div class="merchant-option'.$unitPriceDiscountClass.'" data-property="unit-price-discount" data-price-discount="field" data-price-discount-reference="'.$eItem['id'].'">';
								$h .= '<div class="merchant-trash">';
									$h .= new \product\PriceUi()->getDiscountTrashAddon($eItem['id'], 'Merchant.declinePriceSteps(); Merchant.recalculate();');
								$h .= '</div>';
							$h .= '</div>';
							$h .= '<a onclick="Merchant.keyboardToggle(this)" data-property="unit-price-discount" class="merchant-field'.$unitPriceDiscountClass.'" data-price-discount="field" data-price-discount-reference="'.$eItem['id'].'">';
								$h .= $form->number('unitPriceDiscount['.$eItem['id'].']', $hasDiscountPrice ? $formatInput($unitPriceDisplayed($eItem['unitPrice'])) : NULL, $unitPriceAttributes);
								$h .= '<div class="merchant-value" id="merchant-'.$eItem['id'].'-unit-price-discount">'.$format(Item::UNIT_PRICE, abs($unitPriceDisplayed($eItem['unitPrice']) ?? 0.0), 4).'</div>';
							$h .= '</a>';
							$h .= '<a onclick="Merchant.keyboardToggle(this.previousSibling)" class="merchant-unit'.$unitPriceDiscountClass.'" data-property="unit-price-discount" data-price-discount="field" data-price-discount-reference="'.$eItem['id'].'">';
								$h .= $unitPriceUnit;
							$h .= '</a>';

							if($including) {
								$h .= '<div class="merchant-including'.$unitPriceDiscountClass.'" data-property="unit-price-discount" data-price-discount="field" data-price-discount-reference="'.$eItem['id'].'">';
									$h .= new \product\PriceUi()->getIncludingInfo($hasDiscountPrice ? $eItem['unitPrice'] : NULL);
								$h .= '</div>';
							}

							// Le barème, en rappel : le prix baisse tout seul quand la quantité franchit un
							// palier, et rien ne disait au vendeur lesquels existent — il ne pouvait ni les
							// annoncer, ni viser le seuil suivant (arbitrage, 2026-09-09).
							// En gabarit, le bloc se rend même sans paliers : la grille du client peut en donner à un article qui
							// n'en a pas au marché, et l'appareil le montre
							if(
								$priceSteps or
								$template
							) {

								$hide = $priceSteps ? '' : ' hide';
								$volumes = $template ? ' data-market-device-volumes' : '';

								$h .= '<div class="merchant-label form-control-label'.$hide.'"'.$volumes.'>'.s("Remises").'</div>';
								$h .= '<div class="merchant-option'.$hide.'"'.$volumes.'></div>';
								$h .= '<div class="merchant-volumes'.$hide.'"'.$volumes.'>';
									$h .= $priceSteps ? \product\ProductUi::getVolumes(
										$priceSteps,
										$eItem['unit'],
										$eItem['packaging'],
										stacked: TRUE,
										appliedPrice: ($eItem['number'] === NULL) ? NULL : $unitPriceDisplayed($eItem->getPriceStepsUnitPrice($eItem['number']))
									) : '<div class="badges badges-stacked"></div>';
								$h .= '</div>';

							}

							if($template) {
								$h .= '<template data-market-device-template="volume"><span class="badge badge-info">'.\Asset::icon('graph-down-arrow').' </span></template>';
							}

							$h .= '<div class="merchant-label form-control-label" data-wrapper="price['.$eItem['id'].']">'.s("Montant").'</div>';
							$h .= '<div class="merchant-option" data-property="'.Item::PRICE.'">';
								$h .= $actions(Item::PRICE);
							$h .= '</div>';
							// Tenu sous un prix saisi toutes taxes comprises : `merchant.js` ne le rouvre jamais, et le montant reste dans la base de la vente
							$h .= '<a onclick="Merchant.keyboardToggle(this)" data-property="'.Item::PRICE.'" class="merchant-field'.($including ? ' disabled' : '').'">';
								$h .= $form->number('price['.$eItem['id'].']', $formatInput($eItem['price']), ['step' => 0.01] + ($including ? ['disabled' => 'disabled'] : []));
								$h .= '<div class="merchant-value" id="merchant-'.$eItem['id'].'-price">'.$format(Item::PRICE, $eItem['price']).'</div>';
							$h .= '</a>';
							$h .= '<a onclick="Merchant.keyboardToggle(this.previousSibling)" class="merchant-unit">';
								$h .= $including ? '€ '.$eSale->getTaxes() : '€';
							$h .= '</a>';

							$h .= '<div style="grid-column: span 2">';

								$h .= '<a onclick="Merchant.switchKeyboard(this)" class="merchant-switch merchant-switch-keyboard-link btn btn-outline-primary">'.\Asset::icon('keyboard').'</a> ';

								// La ligne de l'appareil porte l'id de l'article du marché : son retrait, rendu caché, n'en
								// poste aucun, et sa caisse le montre quand la vente en cours a la ligne
								if($template) {
									$h .= '<a class="btn btn-outline-primary hide" data-market-device-tile-show="sold" data-market-device-action="remove" '.attr('data-market-device-confirm', s("L'article sera retiré de cette vente. Continuer ?")).'>';
										$h .= '<span class="hide-xxs-down">'.s("Supprimer").'</span>';
										$h .= '<span class="hide-xs-up">'.\Asset::icon('trash').'</span>';
									$h .= '</a>';
								} else if(
									$showDelete and
									$eItem['number'] !== NULL
								) {
									$h .= '<a data-ajax="/selling/item:doDelete" post-id="'.$eItem['id'].'" class="btn btn-outline-primary" data-confirm="'.s("L'article sera retiré de cette vente. Continuer ?").'">';
										$h .= '<span class="hide-xxs-down">'.s("Supprimer").'</span>';
										$h .= '<span class="hide-xs-up">'.\Asset::icon('trash').'</span>';
									$h .= '</a>';
								}

							$h .= '</div>';
							$h .= '<div class="merchant-submit">';
								// Après les champs : `merchant.js` trouve le prix unitaire par `[name^="unitPrice"]`
								if($including) {
									$h .= $form->hidden('unitPriceInput['.$eItem['id'].']', \product\Configuration::INCLUDING);
								}
								$h .= $form->submit(s("Enregistrer"));
							$h .= '</div>';

						$h .= '</div>';

					$h .= $form->close();

				$h .= '</div>';
				$h .= '<div class="merchant-keyboard disabled"></div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

}
?>
