<?php
namespace selling;

class ItemUi {

	public function __construct() {

		\Asset::css('selling', 'item.css');
		\Asset::js('selling', 'item.js');

	}

	public static function getNumber(\Collection $cItem) {
		return p('{value} article', '{value} articles', $cItem->count());
	}

	/**
	 * Le titre d'une composition, sa date ou sa période, et un cadenas quand elle ne se modifie plus.
	 */
	public static function getCompositionTitle(Sale $eSale): string {

		if(
			$eSale['compositionEndAt'] === NULL or
			$eSale['deliveredAt'] === $eSale['compositionEndAt']
		) {
			$title = s("Composition du {value}", \util\DateUi::numeric($eSale['deliveredAt']));
		} else {
			$title = s("Composition du {from}<small> au {to}</small>", ['from' => \util\DateUi::numeric($eSale['deliveredAt']), 'to' => \util\DateUi::numeric($eSale['compositionEndAt']), 'small' => '<small class="color-muted" style="font-weight: normal">']);
		}

		if($eSale->acceptUpdateComposition() === FALSE) {
			$title .= ' '.\Asset::icon('lock-fill');
		}

		return $title;

	}

	/**
	 * `$compositionHarvest`, la date de la prochaine livraison de la composition qui sera livrée, ajoute
	 * à ses gestes le total à récolter de ce jour-là, dans la page Paniers et sur la fiche du produit.
	 * Avec `$compositionFold`, la composition dépliée se replie sur son titre (`util-fold`).
	 */
	public function getBySale(Sale $eSale, \Collection $cItem, bool $isPreparing = FALSE, \Collection $cSubscription = new \Collection(), ?string $compositionHarvest = NULL, bool $compositionFold = FALSE) {

		$eItemCreate = new Item([
			'sale' => $eSale,
			'structure' => $eSale['structure']
		]);

		$fold = ($compositionFold and $eSale->isComposition());

		$heading = '';
		$h = '';

		if($eSale->isComposition()) {

			$title = self::getCompositionTitle($eSale);

			$heading = '<h3 class="mb-1">'.($fold ? \main\DesignUi::getFoldHead('<span>'.$title.'</span>') : $title).'</h3>';

			$h .= new CompositionUi()->getValue($eSale, $cItem->count(), new CompositionUi()->getActions($eSale, $compositionHarvest));

		}

		// Une composition reçoit ses produits par « Modifier la composition » (retour du 2026-12-05)
		if(
			$eSale->isComposition() === FALSE and
			$eSale->acceptCreateItems() and
			$eItemCreate->canCreate()
		) {

			$form = new \util\FormUi();

			$eItem = new Item([
				'structure' => $eSale['structure'],
				'sale' => $eSale
			]);

			$new = '<div id="item-create-'.$eSale['id'].'" data-sale="'.$eSale['id'].'">';

				$new .= $form->dynamicField($eItem, 'product', function($d) use($eSale) {
					$d->autocompleteDispatch = '#item-create-'.$eSale['id'];
					$d->placeholder = s("Ajouter un produit");
					$d->autocompleteBody = function(\util\FormUi $form, Item $e) {
						$e->expects(['structure']);
						return [
							'structure' => $e['structure']['id'],
							'new' => TRUE
						];
					};
					$d->attributes['class'] = 'form-control-lg';
				});

				$new .= $this->getCreateArticle($eSale);

			$new .= '</div>';

		} else {
			$new = '';
		}

		if(
			$eSale['comment'] and
			$eSale->canReadComment()
		) {
			$h .= '<div class="util-note">';
				$h .= '<span class="util-note-pin">'.\Asset::icon('pin-angle-fill').'</span>';
				$h .= '<h4>'.s("Commentaire interne").'</h4>';
				$h .= \util\TextUi::multiline($eSale['comment']);
			$h .= '</div>';
		}

		if($eSale['shopComment']) {
			$h .= '<div class="util-block">';
				$h .= '<h4>'.s("Commentaire laissé par le client").'</h4>';
				$h .= \util\TextUi::multiline($eSale['shopComment']);
			$h .= '</div>';
		}

		if($eSale->isComposition() === FALSE) {
			if($eSale->isMarketPreparing()) {
				$itemsTitle = s("Articles disponibles à la vente");
				$articles = $cItem->count();
			} else if($isPreparing) {
				$itemsTitle = s("Articles à préparer");
				$articles = $cItem->find(fn($eItem) => $eItem['prepared'] === FALSE)->count();
			} else {
				$itemsTitle = s("Articles");
				$articles = $cItem->count();
			}

			$h .= \main\DesignUi::getTitle(
				'h3',
				$itemsTitle.'  '.\main\DesignUi::getCounter($articles, attributes: ['id' => 'item-count']),
				(
					$eSale->isComposition() === FALSE and
					$eSale->acceptCreateItems() and
					$eItemCreate->canCreate()
				) ? '<a href="/selling/item:createCollection?sale='.$eSale['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter plusieurs produits").'</a>' : ''
			);

		}

		if($cItem->empty()) {

			if($eSale->isComposition()) {

				if($eSale->acceptCreateItems()) {
					$buttons = '';
					if($eSale->assertUpdate()) {
						$buttons = '<a href="/selling/sale:update?id='.$eSale['id'].'" class="btn btn-primary">'.s("Choisir les produits").'</a>';
					}
					$h .= \main\DesignUi::getBlockEmpty(s("La composition est encore vide"), buttons: $buttons);
				} else {
					$h .= \main\DesignUi::getBlockEmpty(s("Aucun article n'a été ajouté à cette vente"));
				}

			} else if($eSale->acceptCreateItems()) {

				$h .= '<p class="util-empty">';

					if($eSale->isMarket()) {
						$h .= s("Il n'y a pas encore d'article à vendre !");
					} else {
						$h .= s("Il n'y a pas encore d'article dans cette vente !");
					}

				$h .= '</p>';

				$h .= $new;

			} else {
				$h .= '<div class="util-empty">';
					$h .= s("Aucun article n'a été ajouté à cette vente.");
				$h .= '</div>';
			}


		} else {

			// La saisie rapide d'un article, qu'une cellule de la liste ouvre (`SellingItemKeypad.open()`), seulement sur
			// un article qui se modifie : une feuille qu'aucune cellule n'ouvre pèse sur la page pour rien
			$keypad = new KeypadUi();

			foreach($cItem as $eItem) {
				if($eItem->assertUpdate()) {
					$h .= $keypad->getSheet($eSale, $eItem, $eSale->isComposition() ? [] : self::getPriceSteps($eItem));
				}
			}

			if($eSale->isPass()) {
				$h .= \main\DesignUi::getCallout('info', s("Vous ne pouvez pas modifier les articles de cette vente car elle est rattachée à un abonnement."));
			} else if($eSale['invoice']->notEmpty()) {
				$h .= \main\DesignUi::getCallout('info', s("Vous ne pouvez plus modifier les articles de cette vente car une facture a été éditée."));
			} else if($eSale['preparationStatus'] === Sale::DELIVERED) {
				$h .= \main\DesignUi::getCallout('info', $eSale->isPassSubscription() ? s("Vous ne pouvez pas modifier les articles de cette vente car elle est rattachée à un abonnement.") : s("Vous ne pouvez plus modifier les articles de cette vente car elle a été marquée comme livrée."));
			}

			$h .= $this->getItemsTable($eSale, $cItem, $isPreparing, cSubscription: $cSubscription);

			$h .= $new;

		}

		if($fold) {
			return \main\DesignUi::getFold($heading, $h, TRUE, 'mb-2', ['id' => 'composition-'.$eSale['id']]);
		}

		return '<div class="mb-2">'.$heading.$h.'</div>';

	}

	public function getItemsTable(Sale $eSale, \Collection $cItem, bool $isPreparing = FALSE, array $hide = [], \Collection $cSubscription = new \Collection()): string {

		$withVat = (
			$isPreparing === FALSE and
			$eSale['hasVat'] and
			$eSale->isComposition() === FALSE
		);
		$withPackaging = $cItem->contains(fn($eItem) => ($eItem['packaging'] !== NULL));
		// En préparation, la première colonne est déjà l'interrupteur « Préparé »
		$withBatch = (
			$isPreparing === FALSE and
			in_array('actions', $hide) === FALSE and
			$cItem->contains(fn($eItem) => self::isDeletable($eItem))
		);
		$columns = 0;

		$h = '<div class="stick-xs">';

			$h .= '<table class="tbody-even item-item-wrapper"'.($withBatch ? ' data-batch="#batch-item"' : '').'>';

				$h .= '<thead>';
					$h .= '<tr>';
						if($withBatch) {
							$h .= '<th class="td-checkbox">';
								$h .= '<label>';
									$h .= new \util\FormUi()->inputCheckbox(NULL, '1', ['class' => 'batch-all', 'onclick' => 'Item.toggleSelection(this)']);
								$h .= '</label>';
							$h .= '</th>';
						}
						$h .= '<th class="item-item-vignette">';
							if($isPreparing) {
								$h .= s("Préparé");
							}
						$h .= '</th>';

						$columns++;
						$h .= '<th class="item-item-name"><span class="hide-sm-down">'.ItemUi::p('name')->label.'</span></th>';

						if($withPackaging) {
							$columns++;
							$h .= '<th>'.s("Colis").'</th>';
						}

						$columns++;
						$h .= '<th class="text-end">'.s("Quantité").'</th>';

						$columns++;
						$h .= '<th class="text-end">';
							$h .= ItemUi::p('unitPrice')->label;
							if($eSale['hasVat']) {
								$h .= ' <span class="util-annotation">'.($eSale->isUnitPriceIncluding() ? s("TTC") : $eSale->getTaxes()).'</span>';
							}
						$h .= '</th>';

						if(
							$eSale->isMarket() === FALSE or
							$eSale->isMarketPreparing() === FALSE
						) {
							$columns++;
							$h .= '<th class="text-end">';
								$h .= ItemUi::p('price')->label;
								if($eSale['hasVat']) {
									$h .= ' <span class="util-annotation">'.$eSale->getTaxes().'</span>';
								}
							$h .= '</th>';
						}
						if($withVat) {
							$columns++;
							$h .= '<th class="item-item-vat text-center hide-xs-down">'.s("TVA").'</th>';
						}

						// Au téléphone et sur une petite tablette, la roue est sur la ligne du nom
						if(in_array('actions', $hide) === FALSE) {
							$h .= '<th class="hide-sm-down"></th>';
						}

					$h .= '</tr>';
				$h .= '</thead>';

				$h .= $this->getItemsBody($eSale, $cItem, $isPreparing, $columns, $withPackaging, $withVat, $withBatch, $hide, $cSubscription);

		$h .= '</table>';

		$h .= '</div>';

		if($withBatch) {
			$h .= $this->getBatch();
		}

		return $h;
	}

	/**
	 * Un article se coche quand sa roue propose « Supprimer l'article » (`getUpdate()`).
	 */
	protected static function isDeletable(Item $eItem): bool {
		return (
			$eItem->assertUpdate() and
			$eItem->assertDelete()
		);
	}

	public function getBatch(): string {

		$danger = '<a data-ajax-submit="/selling/item:doDeleteCollection" data-confirm="'.s("Confirmer la suppression de ces articles ?").'" class="batch-item">';
			$danger .= \Asset::icon('trash');
			$danger .= '<span>'.s("Supprimer").'</span>';
		$danger .= '</a>';

		return \util\BatchUi::group('batch-item', '', $danger, title: s("Pour les articles sélectionnés"));

	}

	protected function getCreateArticle(Sale $eSale): string {

		$h = '<div class="item-add-scratch">';
			$h .= '<a data-dropdown="bottom-end" class="dropdown-toggle">'.s("Ajouter un article sans référence de produit").'</a>';
			$h .= '<div class="dropdown-list">';
				$h .= '<div class="dropdown-title">'.s("Nouvel article").'</div>';
				$h .= '<a href="/selling/item:create?sale='.$eSale['id'].'&nature='.Item::GOOD.'" class="dropdown-item">'.s("Livraison de bien").'</a>';
				$h .= '<a href="/selling/item:create?sale='.$eSale['id'].'&nature='.Item::SERVICE.'" class="dropdown-item">'.s("Prestation de service").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getItemsBody(Sale $eSale, \Collection $cItem, bool $isPreparing, int $columns, bool $withPackaging, bool $withVat, bool $withBatch, array $hide, \Collection $cSubscription): string {

		$isUnitPriceIncluding = $eSale->isUnitPriceIncluding();

		$h = '';

		foreach($cItem as $eItem) {

			if($isPreparing) {

				$vignette = \util\TextUi::switch([
					'data-reference' => 'item-prepared-switch-'.$eItem['id'],
					'data-ajax' => '/selling/item:doUpdatePrepared',
					'post-id' => $eItem['id'],
					'post-prepared' => $eItem['prepared'] ? FALSE : TRUE
				], $eItem['prepared']);

			} else {

				if($eItem['product']->notEmpty()) {
					$vignette = \product\ProductUi::getVignette($eItem['product'], '2.25rem');
				} else {
					$vignette = '';
				}

			}

			$quality = \product\ProductUi::getMarksLogos($eItem, '1.5rem');
			// À l'écran, le complément s'affiche toujours et la référence suit le réglage des documents, pour que la vente
			// nomme l'article comme ses documents
			$documentItemDetails = $eItem['structure']->conf(Configuration::class)['documentItemDetails'];
			$details = self::getDetails($eItem, TRUE, $documentItemDetails->value(Configuration::REFERENCE));

			if($eItem['nature'] === Item::SERVICE) {
				$details[] = s("Prestation de service");
			}

			if(
				($eSale['discountPercent'] > 0 or
				$eSale['discountValue'] > 0) and
				$eItem->isInDiscountBase() === FALSE
			) {
				$details[] = '<span>'.s("Pas de remise").'</span>';
			}

			$product = '<div class="item-item-product">';
				$product .= '<div>';
					$product .= self::getInfos($eItem);
					if(
						$eItem['subscription']->notEmpty() and
						$cSubscription->offsetExists($eItem['subscription']['id'])
					) {
						$eSubscription = $cSubscription[$eItem['subscription']['id']];
						$product .= ' '.self::getSubscription($eSubscription, \amap\SubscriptionUi::url($eSale['structure'], $eSubscription));
					}
					// La page de la vente accroche `ePassDelivery` à toute vente qu'elle lit : la vente d'une livraison et celle de la
					// souscription mènent à la fiche de l'abonné
					if($eSale->offsetExists('ePassDelivery')) {
						if($eSale['ePassDelivery']->notEmpty()) {
							$product .= ' '.\pass\PassUi::getItemBadge($eSale['ePassDelivery']['pass']);
						} else if($eSale->isPassSubscription()) {
							$product .= ' '.\pass\PassUi::getSubscriptionBadge($eSale['pass']);
						}
					}
					if($details) {
						$product .= '<div class="item-item-product-description">';
							$product .= implode(' | ', $details);
						$product .= '</div>';
					}
				$product .= '</div>';
				if($quality) {
					$product .= '<span class="item-item-product-quality">'.$quality.'</span>';
				}
			$product .= '</div>';

			$h .= '<tbody>';

				// La ligne du nom n'existe qu'au téléphone et sur une petite tablette : sa vignette couvre la colonne des cases, et le nom celle
				// de la roue, pour que la ligne des quantités prenne toute la largeur
				$h .= '<tr class="hide-md-up">';
					$h .= '<td class="td-vignette"'.($withBatch ? ' colspan="2"' : '').'>'.$vignette.'</td>';
					if(in_array('actions', $hide) === FALSE) {
						$h .= '<td colspan="'.($columns + 1).'">';
							$h .= '<div class="item-item-head">';
								$h .= $product;
								if($eItem->canWrite()) {
									$h .= $this->getUpdate($eItem);
								}
							$h .= '</div>';
						$h .= '</td>';
					} else {
						$h .= '<td colspan="'.$columns.'">'.$product.'</td>';
					}
				$h .= '</tr>';
				$h .= '<tr>';
					if($withBatch) {
						$h .= '<td class="td-checkbox">';
							if(self::isDeletable($eItem)) {
								$h .= '<label>';
									$h .= new \util\FormUi()->inputCheckbox('batch[]', $eItem['id'], ['oninput' => 'Item.changeSelection()']);
								$h .= '</label>';
							}
						$h .= '</td>';
					}
					$h .= '<td class="item-item-vignette"><div class="hide-sm-down">'.$vignette.'</div></td>';
					$h .= '<td class="item-item-name"><div class="hide-sm-down">'.$product.'</div></td>';

					if($withPackaging) {

						$h .= '<td class="item-item-packaging">';

							if($eItem['packaging']) {

								$value = '<b>'.$eItem['number'].'</b>';

								if($eItem['locked'] === Item::NUMBER) {
									$h .= '<span class="item-item-locked">'.\Asset::icon('lock-fill').'</span> '.$value;
								} else if($eItem->assertUpdate() === FALSE) {
									$h .= $value;
								} else {
									$h .= '<a onclick="SellingItemKeypad.open(this)" class="util-quick" data-item="'.$eItem['id'].'" data-property="'.Item::NUMBER.'">'.$value.'</a>';
								}

								$h .= '<span class="item-item-packaging-size"> x ';
									if($eItem->assertUpdate()) {
										$h .= '<a onclick="SellingItemKeypad.open(this)" class="util-quick" data-item="'.$eItem['id'].'" data-property="packaging">'.self::getQuantity($eItem['packaging'], $eItem['unit']).'</a>';
									} else {
										$h .= self::getQuantity($eItem['packaging'], $eItem['unit']);
									}
								$h .= '</span>';
							}

						$h .= '</td>';

					}

					$h .= '<td class="item-item-number text-end">';

						if(
							$eItem['product']->empty() or
							$eItem['product']['profile'] !== \product\Product::SHIPPING
						) {

							if($eItem['packaging']) {
								$h .= '<span class="item-item-locked">'.\Asset::icon('lock-fill').'</span> '.self::getQuantity($eItem['number'] * $eItem['packaging'], $eItem['unit']);
							} else {
								$value = self::getQuantity($eItem['number'], $eItem['unit']);

								if($eItem['locked'] === Item::NUMBER) {
									$h .= '<span class="item-item-locked">'.\Asset::icon('lock-fill').'</span> '.$value;
								} else if($eItem->assertUpdate() === FALSE) {
									$h .= $value;
								} else {
									$h .= '<a onclick="SellingItemKeypad.open(this)" class="util-quick" data-item="'.$eItem['id'].'" data-property="number">'.$value.'</a>';
								}

							}

						}

					$h .= '</td>';

					$h .= '<td class="item-item-unit-price text-end">';

						if(
							$eItem['product']->empty() or
							$eItem['product']['profile'] !== \product\Product::SHIPPING
						) {

							if($eItem['unit']) {
								$unit = '<span class="util-annotation">'.\product\UnitUi::getBy($eItem['unit'], short: TRUE).'</span>';
							} else {
								$unit = '';
							}

							$value = '';
							if($eItem['unitPriceInitial'] !== NULL) {
								$value .= new \product\PriceUi()->priceWithoutDiscount($isUnitPriceIncluding ? $eItem->calcUnitPriceIncludingVat($eItem['unitPriceInitial']) : $eItem['unitPriceInitial'], unit: ' '.$unit);
							}
							// Le montant d'une vente importée est celui qu'imprime la balance, somme de tickets clients arrondis un par
							// un : le prix exact qu'on en déduit ne retombe sur aucun prix pratiqué, celui au centime le donne
							if($isUnitPriceIncluding) {
								$value .= \util\TextUi::money($eItem->calcUnitPriceIncludingVat($eItem['unitPrice'])).' '.$unit;
								$value .= '<div class="util-annotation">'.s("{value} HT", \util\TextUi::money($eItem['unitPrice'])).' '.$unit.'</div>';
							} else {
								$value .= \util\TextUi::money($eItem['unitPrice'], precision: $eSale['imported'] ? 2 : NULL).' '.$unit;
							}

							if($eItem['locked'] === Item::UNIT_PRICE) {
								$h .= '<span class="item-item-locked">'.\Asset::icon('lock-fill').'</span> '.$value;
							} else if($eItem->assertUpdate() === FALSE) {
								$h .= $value;
							} else {
								$h .= '<a onclick="SellingItemKeypad.open(this)" class="util-quick" data-item="'.$eItem['id'].'" data-property="unit-price" style="display: block;">'.$value.'</a>';
							}

							if(
								$eSale->isMarket() and
								$eItem['number'] and
								$eItem['price']
							) {

								$realUnitPrice = round($eItem['price'] / $eItem['number'], 2);

								if(abs($realUnitPrice - $eItem['unitPrice']) > 0.1) {
									$h .= '<div class="color-muted text-sm">'.s("({value} en réel)", \util\TextUi::money($realUnitPrice).' '.$unit).'</div>';
								}

							}

						}

					$h .= '</td>';

					if(
						$eSale->isMarket() === FALSE or
						$eSale->isMarketPreparing() === FALSE
					) {
						$h .= '<td class="item-item-price text-end">';
							if($eItem['price'] === NULL) {
								$h .= '?';
							} else {
								$value = \util\TextUi::money($eItem['price']);

								if($eItem['locked'] === Item::PRICE) {
									$h .= '<span class="item-item-locked">'.\Asset::icon('lock-fill').'</span> '.$value;
								} else if($eItem->assertUpdate() === FALSE) {
									$h .= $value;
								} else {
									$h .= '<a onclick="SellingItemKeypad.open(this)" class="util-quick" data-item="'.$eItem['id'].'" data-property="price">'.$value.'</a>';
								}
							}

						$h .= '</td>';
					}

					if($withVat) {

						$h .= '<td class="item-item-vat text-center hide-xs-down">';
							$label = s('{value} %', $eItem['vatRate']);
							if($eItem->acceptUpdate()) {
								$h .= $eItem->quick('vatRate', $label);
							} else {
								$h .= $label;
							}
						$h .= '</td>';

					}

					if(in_array('actions', $hide) === FALSE) {
						if($eItem->canWrite()) {
							$h .= '<td class="item-item-actions td-min-content hide-sm-down">';
								$h .= $this->getUpdate($eItem);
							$h .= '</td>';
						} else {
							$h .= '<td class="hide-sm-down"></td>';
						}
					}

				$h .= '</tr>';

				if($eItem['number'] !== NULL) {
					$h .= $this->getComposition($eSale, $eItem, $columns + (in_array('actions', $hide) ? 0 : 1), 1 + (int)$withPackaging, $withBatch, in_array('actions', $hide) === FALSE);
				}

			$h .= '</tbody>';

		}

		return $h;

	}

	public static function getInfos(Item $eItem): string {
	
		if($eItem['product']->notEmpty()) {

			$h = '';

			if($eItem['product']->canRead()) {
				$h .= '<a href="'.\product\ProductUi::url($eItem['product']).'" class="item-item-h-link">'.encode($eItem['name']).'</a>';
			} else {
				$h .= encode($eItem['name']);
			}

			if($eItem['product']['frozen']) {
				$h .= ' '.\product\ProductUi::getFrozenIcon();
			}

		} else {
			$h = encode($eItem['name']);
		}

		$h .= self::getDistribution($eItem);

		if($eItem['customized']) {
			$h .= ' <span class="badge badge-outline">'.s("Personnalisé").'</span>';
		}

		return $h;
		
	}

	public static function getSubscription(\amap\Subscription $eSubscription, string $url): string {
		return '<a href="'.$url.'" class="btn btn-badge btn-sm badge badge-outline badge-info">'.encode($eSubscription['contract']['name']).'</a>';
	}

	public static function getDistribution(Item $eItem): string {
		
		$h = '';

		if($eItem['distribution'] === Item::RESALE) {
			$h .= ' <span class="badge badge-outline">';
				$h .= \product\ProductUi::p('distribution')->shortValues[$eItem['distribution']];
			$h .= '</span>';
		}

		return $h;

	}

	public static function getDetails(Item $eItem, bool $withAdditional, bool $withReference): array {

		$more = [];

		if($withAdditional and $eItem['additional']) {
			$more[] = '<span>'.encode($eItem['additional']).'</span>';
		}

		if($withReference and $eItem['reference']) {
			$more[] = '<span>'.s("Référence {value}", encode($eItem['reference'])).'</span>';
		}

		if($eItem['origin']) {
			$more[] = '<span>'.s("Origine {value}", encode($eItem['origin'])).'</span>';
		}

		return $more;

	}

	/**
	 * La quantité d'un article sous sa forme courte, sauf quand cette forme recopie le nom au singulier :
	 * elle n'abrège alors rien, et s'accorde comme le nom (« 3 pots » et non « 3 pot »).
	 */
	public static function getQuantity(?float $number, \product\Unit $eUnit): string {

		$short = ($eUnit->empty() or $eUnit['short'] !== $eUnit['singular']);

		return \product\UnitUi::getValue($number, $eUnit, $short);

	}

	/**
	 * Les ingrédients d'un produit composé, chacun sur sa rangée : le nom part sous la désignation et la quantité
	 * finit au bord de la colonne des quantités, dans la même cellule. Elle couvre les deux colonnes, donc garde au
	 * téléphone la largeur des quantités quand la désignation rend la sienne. `$columns` compte les colonnes qui suivent la
	 * vignette, roue comprise quand le tableau en a une, et `$columnsBefore` celles qui précèdent la colonne des
	 * quantités après la vignette, qui ne sont pas les mêmes d'un tableau d'articles à l'autre. Avec `$withActions`, le
	 * tableau a une colonne de roue, où chaque produit d'un panier qui se personnalise (`Item::acceptCustomize()`) reçoit
	 * sa croix.
	 */
	public function getComposition(Sale $eSale, Item $eItem, int $columns, int $columnsBefore, bool $withBatch = FALSE, bool $withActions = FALSE): string {

		$h = '';

		if($eItem['composition']->notEmpty()) {

			$customize = (
				$withActions and
				$eItem->canWrite() and
				$eItem->acceptCustomize()
			);

			// La roue de la ligne du panier tient la dernière colonne : la croix d'un produit s'y aligne
			$columnsAfter = $columns - $columnsBefore - 1 - ($customize ? 1 : 0);

			if($eItem['cItemIngredient']->empty()) {

				$h .= '<tr class="item-item-composition">';
					$h .= '<td'.($withBatch ? ' colspan="2"' : '').'></td>';
					$h .= '<td colspan="'.$columns.'" class="color-muted">'.s("Pas de composition connue au {value}", \util\DateUi::numeric($eSale['deliveredAt'])).'</td>';
				$h .= '</tr>';

			} else {

				foreach($eItem['cItemIngredient'] as $eItemIngredient) {

					$h .= '<tr class="item-item-composition td-vertical-align-middle">';
						$h .= '<td'.($withBatch ? ' colspan="2"' : '').'></td>';
						$name = '<div class="item-item-composition-name">';
							$name .= \product\ProductUi::getVignette($eItemIngredient['product'], '1.5rem');
							$name .= '<span>'.encode($eItemIngredient['name']).'</span>';
							if($eItem['compositionQuantities']) {
								$value = $eItemIngredient['number'] * ($eItemIngredient['packaging'] ?? 1);
								$quantity = self::getQuantity($value, $eItemIngredient['unit']);
								if($customize) {
									$quantity = '<a href="/selling/item:updateIngredient?id='.$eItem['id'].'&ingredient='.$eItemIngredient['id'].'" class="util-quick">'.$quantity.'</a>';
								}
								$name .= '<span class="item-item-composition-number">'.$quantity.'</span>';
							}
						$name .= '</div>';
						$h .= self::getCompositionCells($name, $columnsBefore, $columnsAfter);
						if($customize) {
							// Le dernier produit garde sa croix : le refus de `ItemLib::deleteIngredient()` dit pourquoi il reste
							$h .= '<td class="td-min-content">';
								$h .= '<a data-ajax="/selling/item:doDeleteIngredient" post-id="'.$eItem['id'].'" post-ingredient="'.$eItemIngredient['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('x-lg').'</a>';
							$h .= '</td>';
						}
					$h .= '</tr>';

				}

				if($customize) {

					$h .= '<tr class="item-item-composition">';
						$h .= '<td'.($withBatch ? ' colspan="2"' : '').'></td>';
						$h .= '<td colspan="'.$columns.'">'.$this->getIngredientCreate($eItem).'</td>';
					$h .= '</tr>';

				}

			}

		}

		return $h;

	}

	/**
	 * Le nom et la quantité d'un produit du panier finissent au bord de la colonne des quantités. Au téléphone, où la
	 * désignation rend sa largeur, la même rangée prend aussi les colonnes qui suivent, comme la ligne de l'article :
	 * une cellule masquée ne compte pas dans le tableau, chaque largeur garde donc sa propre cellule.
	 */
	protected static function getCompositionCells(string $name, int $columnsBefore, int $columnsAfter): string {

		if($columnsAfter === 0) {
			return '<td colspan="'.($columnsBefore + 1).'">'.$name.'</td>';
		}

		$h = '<td colspan="'.($columnsBefore + 1).'" class="hide-sm-down">'.$name.'</td>';
		$h .= '<td colspan="'.$columnsAfter.'" class="hide-sm-down"></td>';
		$h .= '<td colspan="'.($columnsBefore + 1 + $columnsAfter).'" class="hide-md-up">'.$name.'</td>'; // Le CSS ne change pas le colspan d'une cellule

		return $h;

	}

	/**
	 * Le champ qui ajoute un produit au panier d'une vente, sous ses produits : la recherche de « Ajouter un produit »
	 * (`getBySale()`), sans les produits composés.
	 */
	protected function getIngredientCreate(Item $eItem): string {

		$form = new \util\FormUi();

		$id = 'item-ingredient-create-'.$eItem['id'];

		$h = '<div id="'.$id.'" data-item="'.$eItem['id'].'">';

			$h .= $form->dynamicField(new Item([
				'structure' => $eItem['structure'],
				'sale' => $eItem['sale']
			]), 'product', function($d) use($eItem, $id) {
				$d->name = 'product-'.$eItem['id'];
				$d->autocompleteDispatch = '#'.$id;
				$d->placeholder = s("Ajouter au {value}", $eItem['name']);
				// Un produit déjà dans le panier se change par sa quantité, il n'est pas proposé
				$d->autocompleteBody = function(\util\FormUi $form, Item $e) use($eItem) {
					$e->expects(['structure', 'sale' => ['type']]);
					return [
						'structure' => $e['structure']['id'],
						'type' => $e['sale']['type'],
						'withComposition' => FALSE,
						'exclude' => implode(',', $eItem['cItemIngredient']->getColumnCollection('product')->getIds())
					];
				};
			});

		$h .= '</div>';

		return $h;

	}

	public function createIngredient(Item $eItem, \product\Product $eProduct): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eItem);
		$h .= $form->hidden('product', $eProduct);

		$h .= $form->group(
			self::p('product')->label,
			\product\ProductUi::getVignette($eProduct, '3rem').'  '.encode($eProduct->getName(withPrincipal: TRUE))
		);

		$h .= $form->group(
			self::getIngredientQuantityLabel($eItem),
			self::getIngredientQuantityField($form, NULL, $eProduct['unit'])
		);

		return new \Panel(
			id: 'panel-item-ingredient-create',
			title: s("Ajouter au {value}", encode($eItem['name'])),
			dialogOpen: $form->openAjax('/selling/item:doCreateIngredient', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Ajouter le produit"), ['class' => 'btn btn-primary btn-lg'])
		);

	}

	public function updateIngredient(Item $eItem, Item $eItemIngredient): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eItem);
		$h .= $form->hidden('ingredient', $eItemIngredient);

		$h .= $form->group(
			self::p('product')->label,
			\product\ProductUi::getVignette($eItemIngredient['product'], '3rem').'  '.encode($eItemIngredient['name'])
		);

		$h .= $form->group(
			self::getIngredientQuantityLabel($eItem),
			self::getIngredientQuantityField($form, $eItemIngredient['number'] * ($eItemIngredient['packaging'] ?? 1), $eItemIngredient['unit'])
		);

		return new \Panel(
			id: 'panel-item-ingredient-update',
			title: encode($eItem['name']),
			dialogOpen: $form->openAjax('/selling/item:doUpdateIngredient', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Enregistrer"), ['class' => 'btn btn-primary btn-lg'])
		);

	}

	/**
	 * La quantité d'un produit du panier vendu vaut pour tous les paniers de la ligne, pas pour un seul (glaçon du
	 * 2026-12-05) : le libellé le dit dès que la ligne en porte plusieurs.
	 */
	protected static function getIngredientQuantityLabel(Item $eItem): string {

		$eItem->expects(['number', 'packaging']);

		$baskets = $eItem['number'] * ($eItem['packaging'] ?? 1);

		if($baskets == 1) {
			return self::p('number')->label;
		}

		return s("Quantité pour les {value} paniers", \util\TextUi::number(round($baskets, 2), NULL));

	}

	protected static function getIngredientQuantityField(\util\FormUi $form, ?float $quantity, \product\Unit $eUnit): string {

		return $form->inputGroup(
			$form->number('number', $quantity, ['step' => 0.01, 'autofocus']).
			$form->unit(\product\UnitUi::getSingular($eUnit->empty() ? 'empty' : $eUnit))
		);

	}

	public function getByProduct(\Collection $cItem) {

		if($cItem->empty()) {

			$h = '<p class="util-empty">';
				$h .= s("Vous n'avez encore jamais vendu ce produit.");
			$h .= '</p>';

			return $h;

		}

		$h = '<table class="tr-even stick-xs">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th></th>';
					$h .= '<th>'.s("Client").'</th>';
					$h .= '<th class="text-end">'.s("Quantité").'</th>';
					$h .= '<th class="text-end item-product-unit-price">'.ItemUi::p('unitPrice')->label.'</th>';
					$h .= '<th class="text-end">'.ItemUi::p('price')->label.'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				foreach($cItem as $eItem) {

					$h .= '<tr>';

						$h .= '<td class="td-min-content">';
							$h .= \util\DateUi::numeric($eItem['deliveredAt']);
						$h .= '</td>';

						$h .= '<td>';
							$h .= '<a href="'.\selling\SaleUi::url($eItem['sale']).'" class="btn btn-outline-number btn-sm">'.\selling\SaleUi::getName($eItem['sale']).'</a>';
						$h .= '</td>';

						$h .= '<td>';
							$h .= CustomerUi::link($eItem['customer']);
						$h .= '</td>';

						$h .= '<td class="text-end">';
							$h .= \product\UnitUi::getValue($eItem['quantity'], $eItem['unit'], TRUE);
						$h .= '</td>';

						$h .= '<td class="text-end item-product-unit-price">';
							if($eItem['unit']) {
								$unit = '<span class="util-annotation">'.\product\UnitUi::getBy($eItem['unit'], short: TRUE).'</span>';
							} else {
								$unit = '';
							}
							$h .= \util\TextUi::money($eItem['unitPrice']).' '.$unit;
						$h .= '</td>';

						$h .= '<td class="text-end">';
							if($eItem['price'] !== NULL) {
								$h .= \util\TextUi::money($eItem['price']);
								$h .= $eItem['sale']['hasVat'] ? ' <span class="util-annotation">'.$eItem['sale']->getTaxes().'</span>' : '';
							}
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	public function getSummary(\structure\Structure $eStructure, ?string $date, \Collection $cSale, \Collection $ccItemProduct, \Collection $ccItemSale, \Collection $cPaymentMethod, ?string $display = NULL) {

		if($cSale->empty()) {
			$h = '<div class="util-empty">'.s("Il n'y a aucune commande à préparer pour ce jour").'</div>';
		} else {

			$h = '';

			$h .= '<div class="tabs tabs-h" id="item-preparation-wrapper">';

				$h .= '<div class="tabs-item">';
					$h .= \main\DesignUi::getTabItem('summary', s("Synthèse"), TRUE);
					$h .= \main\DesignUi::getTabItem('product', s("Par produit"));
					$h .= \main\DesignUi::getTabItem('sale', s("Par vente"));
				$h .= '</div>';

				$h .= '<div id="item-preparation">';
					$h .= '<div data-tab="summary" class="tab-panel selected">';
						$h .= $this->getItemsBySummary($cSale, $ccItemProduct);
						$h .= '<h3>'.s("État des ventes").'</h3>';
						$h .= new SaleUi()->getListSales($eStructure, $cSale, hide: ['paymentMethod', 'batch'], cPaymentMethod: $cPaymentMethod);
					$h .= '</div>';
					$h .= '<div data-tab="product" class="tab-panel">';
						$h .= $this->getItemsByProduct($cSale, $ccItemProduct);
					$h .= '</div>';
					$h .= '<div data-tab="sale" class="tab-panel">';
						$h .= $this->getItemsBySale($cSale, $ccItemSale);
					$h .= '</div>';
				$h .= '</div>';

			$h .= '</div>';

		}

		$title = $date ?
			s("Ventes pour le {value}", lcfirst(\util\DateUi::getDayName(date('N', strtotime($date)))).' '.\util\DateUi::textual($date, \util\DateUi::DAY_MONTH)) :
			s("Ventes sélectionnées");

		// Une vue choisie par le lien (`$display`) ne suit pas la préférence que le commutateur enregistre : il n'apparait pas
		if(
			$display === NULL and
			$ccItemProduct->contains(fn($eItem) => $eItem['containsComposition'] or $eItem['containsIngredient'], depth: 2)
		) {
			$header = '<div style="display: flex; justify-content: space-between; align-items: center">';
				$header .= '<h2 class="panel-title">'.$title.'</h2>';
				$header .= SaleUi::getCompositionSwitch($eStructure, 'btn-outline-primary');
			$header .= '</div>';
		} else {
			$header = '<h2 class="panel-title">'.$title.'</h2>';
		}

		return new \Panel(
			id: 'panel-item-summary',
			header: $header,
			body: $h
		);

	}

	public function getItemsBySummary(\Collection $cSale, \Collection $ccItem): string {

		$middle = ceil($ccItem->count() / 2);
		$ccItemFirst = $ccItem->slice(0, $middle);
		$ccItemLast = $ccItem->slice($middle);

		$h = '<div class="item-day-summary">';

		foreach([$ccItemFirst, $ccItemLast] as $ccItemChunk) {

			$h .= '<table>';

				$h .= '<tbody>';

				foreach($ccItemChunk as $cItem) {

					$eProduct = $cItem->first()['product'];
					$total = $cItem->reduce(fn($eItem, $v) => ($eItem['number'] !== NULL) ? (($v ?? 0) + ($eItem['packaging'] ?? 1) * $eItem['number']) : $v, NULL);

					$h .= '<tr>';
						$h .= '<td class="td-min-content">'.\product\ProductUi::getVignette($eProduct, '3rem').'</td>';
						$h .= '<td class="item-day-product-name">';
							$h .= encode($eProduct->getName(withPrincipal: TRUE));
							if($eProduct['additional']) {
								$h .= ' <br class="hide-lg-up"/><small class="color-muted"><u>'.encode($eProduct['additional']).'</u></small>';
							}
						$h .= '</td>';
						$h .= '<td class="text-end" style="padding-right: 1rem">';
							$h .= '&nbsp;<span class="annotation color-order">'.\product\UnitUi::getValue($total, $cItem->first()['unit'], TRUE).'</span>';
						$h .= '</td>';
					$h .= '</tr>';


				}

				$h .= '</tbody>';
			$h .= '</table>';

		}

		$h .= '</div>';

		return $h;

	}

	public function getItemsByProduct(\Collection $cSale, \Collection $ccItem): string {

		$h = '<div class="item-day-wrapper">';

		foreach($ccItem as $cItem) {

			$eProduct = $cItem->first()['product'];
			$total = $cItem->reduce(fn($eItem, $v) => $eItem['number'] !== NULL ? (($v ?? 0) + ($eItem['packaging'] ?? 1) * $eItem['number']) : $v, NULL);

			$h .= '<div class="item-day-one">';
				$h .= '<div class="item-day-product">';
					$h .= \product\ProductUi::getVignette($eProduct, '3rem');
					$h .= '<div class="item-day-product-name">';
						$h .= encode($eProduct->getName(withPrincipal: TRUE));
						$h .= '&nbsp;<span class="annotation color-order">'.\product\UnitUi::getValue($total, $cItem->first()['unit'], TRUE).'</span>';
						if($eProduct['additional']) {
							$h .= '<div><small class="color-muted"><u>'.encode($eProduct['additional']).'</u></small></div>';
						}
					$h .= '</div>';
				$h .= '</div>';

				$h .= '<ul class="item-day-sales">';

					foreach($cItem as $eItem) {

						$customer = '<a href="'.SaleUi::url($eItem['sale']).'" class="badge badge-'.$cSale[$eItem['sale']['id']]['preparationStatus'].'">'.$eItem['sale']['document'].'</a> ';
						$customer .= '<a href="'.SaleUi::url($eItem['sale']).'">'.encode($eItem['customer']->getName()).'</a>';

						$h .= '<li>';

						if($eItem['packaging']) {
							$h .= p("<b>{number} colis</b> de {quantity} {arrow} {customer}", "<b>{number} colis</b> de {quantity} {arrow} {customer}", $eItem['number'], ['number' => $eItem['number'], 'arrow' => \Asset::icon('arrow-right'), 'quantity' => '<b>'.\product\UnitUi::getValue($eItem['packaging'], $eItem['unit'], TRUE).'</b>', 'customer' => $customer]);
						} else {
							$h .= s("{quantity} {arrow} {customer}", ['quantity' => '<b>'.\product\UnitUi::getValue($eItem['number'], $eItem['unit'], TRUE).'</b>', 'customer' => $customer, 'arrow' => \Asset::icon('arrow-right')]);
						}

						$h .= '</li>';

					}

				$h .= '</ul>';
			$h .= '</div>';


		}
		$h .= '</div>';

		return $h;

	}

	public function getItemsBySale(\Collection $cSale, \Collection $ccItem): string {

		$h = '<div class="item-day-wrapper">';

		foreach($ccItem as $cItem) {

			$eSale = $cItem->first()['sale'];
			$eCustomer = $cItem->first()['customer'];

			$h .= '<div class="item-day-one">';
				$h .= '<div class="item-day-product">';
					$h .= '<a href="/vente/'.$eSale['id'].'" class="badge badge-'.$eSale['preparationStatus'].'">'.$eSale['document'].'</a> ';
					$h .= CustomerUi::link($eCustomer);
				$h .= '</div>';

				$h .= '<ul class="item-day-sales">';

					foreach($cItem as $eItem) {

						$h .= '<li>';

						if($eItem['packaging']) {
							$h .= p("<b>{number} colis</b> de {quantity}", "<b>{number} colis</b> de {quantity}", $eItem['number'], ['number' => $eItem['number'], 'quantity' => '<b>'.\product\UnitUi::getValue($eItem['packaging'], $eItem['unit'], TRUE).'</b>']);
						} else {
							$h .= '<b>'.\product\UnitUi::getValue($eItem['number'], $eItem['unit'], TRUE).'</b>';
						}

						$h .= ' '.\Asset::icon('arrow-right').' ';

						if($eItem['product']->notEmpty()) {
							$h .= \product\ProductUi::link($eItem['product'], withPrincipal: TRUE);
						} else {
							$h .= encode($eItem['name']);
						}

						$h .= '</li>';

					}

				$h .= '</ul>';
			$h .= '</div>';


		}
		$h .= '</div>';

		return $h;

	}

	protected function getUpdate(Item $eItem): string {

		if($eItem->isShipping()) {

			if($eItem['sale']->acceptUpdateDelivery()) {
				return '<a href="/selling/sale:update?id='.$eItem['sale']['id'].'" class="btn btn-only-icon btn-sm btn-color-primary">'.\Asset::icon('gear-fill').'</a>';
			} else {
				return '';
			}

		}

		if(
			$eItem->acceptUpdate() === FALSE or
			$eItem->acceptDelete() === FALSE
		) {
			return '';
		}

		$items = '';
		if($eItem->acceptUpdate()) {
			$items .= '<a href="/selling/item:update?id='.$eItem['id'].'" class="dropdown-item">'.s("Modifier l'article").'</a>';
		}
		if(
			$eItem['customized'] and
			$eItem->acceptCustomize()
		) {
			$items .= '<a data-ajax="/selling/item:doUncustomize" post-id="'.$eItem['id'].'" class="dropdown-item" data-confirm="'.s("Remettre dans ce panier le contenu de sa composition ? Vous perdez les changements faits dans cette vente.").'">'.s("Revenir à la composition").'</a>';
		}
		if($eItem->acceptDelete()) {
			$items .= '<a data-ajax="/selling/item:doDelete" post-id="'.$eItem['id'].'" class="dropdown-item" data-confirm="'.s("Supprimer l'article de la vente ?").'">'.s("Supprimer l'article").'</a>';
		}

		return \main\DesignUi::getGear($items, encode($eItem['name']), 'btn-sm');

	}

	public function createCollectionBySale(\structure\Structure $eStructure, Sale $e): \Panel {

		$e->expects(['cProduct', 'cCategory']);

		$form = new \util\FormUi([
			'columnBreak' => 'sm'
		]);

		$title = s("Ajouter des produits");

		if($e['cProduct']->empty()) {

			$h = '<div class="util-block-info">';
				$h .= '<p>'.s("Vous devez d'abord renseigner les produits que vous souhaitez proposer à la vente !").'</p>';
				$h .= '<a href="'.\structure\StructureUi::urlSellingProducts($eStructure).'" class="btn btn-secondary">'.s("Renseigner mes produits").'</a>';
			$h .= '</div>';

			return new \Panel(
				id: 'panel-item-create-collection',
				title: $title,
				body: $h
			);

		} else {

			$h = $form->hidden('sale', $e['id']);
			$h .= $form->dynamicField($e, 'productsList');

			return new \Panel(
				id: 'panel-item-create-collection',
				title: $title,
				dialogOpen: $form->openAjax('/selling/item:doCreateCollection', ['class' => 'panel-dialog']),
				dialogClose: $form->close(),
				body: $h,
				footer: StallUi::accept($e) ? StallUi::getSubmit($e, $form, s("Ajouter les produits")) : $form->submit(s("Ajouter les produits"), ['class' => 'btn btn-primary btn-lg']),
				width: StallUi::getPanelWidth($e)
			);

		}

	}

	public function getCreateByItemField(Sale $eSale, \Collection $cItem, bool $checked = TRUE): string {

		$form = new \util\FormUi();

		$hasPackaging = ($eSale['type'] === Sale::PRO);
		$hasPrice = ($eSale->isMarket() === FALSE);

		$h = $this->getCreateHeader(
			s("Article"),
			$eSale,
			$hasPackaging, $hasPrice, FALSE
		);

		foreach($cItem as $eItem) {

			$eProduct = $eItem['product'];
			$eItem['unitShort'] = TRUE;

			$attributes = [
				'id' => 'items-products-checkbox-'.$eItem['id'],
				'checked' => $checked
			];

			$h .= $this->getCreateLine(
				$form,
				$eSale, $eItem, $eProduct, $eItem,
				$eItem['vatRate'],
				$attributes,
				$hasPackaging, $hasPrice, FALSE
			);

		}

		return $h;

	}


	public function getCreateByProductField(string $source, \Collection $cProduct, \Collection $cCategory, \Collection $cCatalog, \Closure $list): string {

		$hasSold = (
			$source === 'sale' and
			$cProduct->match(fn($eProduct) => $eProduct['soldDays'] !== NULL)
		);

		if($source === 'sale') {
			$categories = $this->getSearchCategories($cProduct, $cCategory);
		} else {
			$categories = [];
		}

		$h = $this->getSearchByProductField($cProduct, $cCatalog, $categories, $hasSold);

		$h .= '<div id="item-create-wrapper" data-source="'.$source.'">';

			if($source === 'sale') {

				$h .= $list($cProduct);

				$h .= \main\DesignUi::getBlockEmpty(s("Aucun produit ne correspond à votre recherche"), attributes: ['id' => 'item-create-empty', 'data-hide' => '1']);

				if($hasSold) {
					$h .= \main\DesignUi::getBlockEmpty(
						s("Aucun produit vendu sur cette période ne correspond à votre recherche"),
						buttons: '<a onclick="Item.showAll()" class="btn btn-outline-primary">'.s("Chercher dans tout le catalogue").'</a>',
						attributes: ['id' => 'item-create-empty-sold', 'data-hide' => '1']
					);
				}

			} else if($cCategory->empty()) {
				$h .= $list($cProduct);
			} else {

				$ccProduct = $cProduct->reindex(['category']);

				$h .= '<div class="tabs tabs-h tabs-h-fold" id="item-create-tabs" onrender="'.encode('Lime.Tab.restore(this)').'">';

					$h .= '<div class="tabs-item">';

						foreach($cCategory as $eCategory) {

							if($ccProduct->offsetExists($eCategory['id']) === FALSE) {
								continue;
							}

							$products = $ccProduct[$eCategory['id']]->find(fn($eProduct) => $eProduct['checked'] ?? FALSE)->count();

							$label = '<span class="badge badge-danger mr-1">'.\Asset::icon('exclamation-circle-fill').'</span>';
							$label .= encode($eCategory['name']);
							$label .= \main\DesignUi::getCounter($products > 0 ? $products : '', 'solid');

							$h .= \main\DesignUi::getTabItem($eCategory['id'], $label);
							$h .= '<style>';
							$h .= '#item-create-tabs:has(.tab-panel[data-tab="'.$eCategory['id'].'"] .form-error-wrapper) .tab-item[data-tab="'.$eCategory['id'].'"] .badge { display: block; }';
							$h .= '</style>';

						}

						if($ccProduct->offsetExists('')) {

							$products = $ccProduct['']->find(fn($eProduct) => $eProduct['checked'] ?? FALSE)->count();

							$label = '<span class="badge badge-danger mr-1">'.\Asset::icon('exclamation-circle-fill').'</span>';
							$label .= s("Non catégorisé");
							$label .= \main\DesignUi::getCounter($products > 0 ? $products : '', 'solid');

							$h .= \main\DesignUi::getTabItem('empty', $label);
							$h .= '<style>';
							$h .= '#item-create-tabs:has(.tab-panel[data-tab="empty"] .form-error-wrapper) .tab-item[data-tab="empty"] .badge { display: block; }';
							$h .= '</style>';

						}

					$h .= '</div>';

					$h .= '<div class="tabs-panel stick-sm">';

						foreach($ccProduct as $category => $cProduct) {

							$h .= '<div class="tab-panel" data-tab="'.($category ?: 'empty').'">';
								$h .= $list($cProduct);
							$h .= '</div>';

						}

					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getSearchCategories(\Collection $cProduct, \Collection $cCategory): array {

		$ccProduct = $cProduct->reindex(['category']);

		if($ccProduct->count() < 2) {
			return [];
		}

		$categories = [];

		foreach($cCategory as $eCategory) {
			if($ccProduct->offsetExists($eCategory['id'])) {
				$categories[$eCategory['id']] = $eCategory['name'];
			}
		}

		if($ccProduct->offsetExists('')) {
			$categories['empty'] = s("Non catégorisé");
		}

		return $categories;

	}

	protected function getSearchByProductField(\Collection $cProduct, \Collection $cCatalog, array $categories, bool $hasSold): string {

		$searchNames = ($cProduct->count() > 20);
		$searchCategories = ($categories !== []);
		$searchCatalogs = $cCatalog->notEmpty();
		$searchSold = ($hasSold and $cProduct->count() > 1);

		if(
			$searchNames === FALSE and
			$searchCategories === FALSE and
			$searchCatalogs === FALSE and
			$searchSold === FALSE
		) {
			return '';
		}

		$form = new \util\FormUi();

		$h = '<div id="item-create-search" data-catalog-current="" class="util-search mb-1">';

			if($searchNames) {

				$h .= $form->searchField($form->text('name', attributes: ['oninput' => 'Item.searchProducts()', 'onfocus' => 'this.select()', 'autocomplete' => 'off', 'placeholder' => s("Tapez..."), 'clearable' => TRUE]), s("Nom de produit"));

			}

			if($searchCategories) {

				$h .= $form->searchField($form->select('category', $categories, NULL, ['onchange' => 'Item.searchProducts()', 'placeholder' => s("Toutes"), 'clearable' => TRUE]), s("Catégorie"));

			}

			if($searchCatalogs) {

				$h .= $form->searchField($form->select('catalog', $cCatalog, attributes: ['onchange' => 'Item.searchProducts()', 'onrender' => 'Item.fillSearchCatalogs(this)', 'clearable' => TRUE]), s("Catalogue"));

			}

			if($searchSold) {

				$h .= $form->searchField($form->select('sold', array_combine(SellingSetting::SOLD_DAYS, array_map(fn(int $days) => s("Vendus ces {value} jours", $days), SellingSetting::SOLD_DAYS)), NULL, ['onchange' => 'Item.searchProducts()', 'placeholder' => s("Tous"), 'clearable' => TRUE]), s("Produits"));

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La liste à cases des produits, pour une vente que l'étal ne prend pas (`StallUi::accept()`), comme une vente
	 * partagée. Chaque ligne y porte son montant.
	 */
	public function getCreateByCategoryField(\util\FormUi $form, Sale $eSale, \Collection $cProduct): string {

		$eSale->expects(['cCategory']);

		$hasPackaging = ($eSale['type'] === Sale::PRO);
		$hasStock = $cProduct->match(fn($eProduct) => $eProduct['stock'] !== NULL);

		$h = $this->getCreateHeader(
			s("Produit"),
			$eSale,
			$hasPackaging, TRUE, $hasStock
		);

		$ccProduct = $cProduct->reindex(['category']);
		$categories = $eSale['cCategory']->getIds();

		if($ccProduct->offsetExists('')) {
			$categories[] = '';
		}

		foreach($categories as $category) {

			if($ccProduct->offsetExists($category) === FALSE) {
				continue;
			}

			if($category === '') {
				if($ccProduct->count() > 1) {
					$h .= '<div class="util-table-title" data-category="empty">'.s("Non catégorisé").'</div>';
				}
			} else {
				$h .= '<div class="util-table-title" data-category="'.$category.'">'.encode($eSale['cCategory'][$category]['name']).'</div>';
			}

			foreach($ccProduct[$category] as $eProduct) {

				$eItem = $eProduct['item'];
				$eItem['unitShort'] = TRUE;

				$attributes = [
					'id' => 'items-products-checkbox-'.$eProduct['id'],
					'onclick' => 'Item.selectProduct(this)'
				];

				if($eProduct['checked'] ?? FALSE) {
					$attributes['checked'] = TRUE;
				}

				if($eItem->exists()) {
					$vatRate = $eItem['vatRate'];
				} else {
					$vatRate = \product\ProductSetting::getVatRate($eSale['structure'], $eProduct['vat']);
				}

				$h .= $this->getCreateLine(
					$form,
					$eSale, $eProduct, $eProduct, $eItem,
					$vatRate,
					$attributes,
					$hasPackaging, TRUE, $hasStock,
					folded: TRUE
				);

			}

		}

		return $h;

	}

	protected function getCreateHeader(
		string $label,
		Sale $eSale,
		bool $hasPackaging, bool $hasPrice, bool $hasStock
	): string {

		$h = '<div class="items-products items-products-'.$eSale['type'].' util-table-header">';

			$h .= '<div style="grid-column: span 3">';
				$h .= $label;
			$h .= '</div>';

			$h .= '<div class="items-products-fields">';
				if($hasPackaging) {
					$h .= '<div class="items-products-packaging">'.s("Colisage").'</div>';
				}
				$h .= '<div class="items-products-unit-price">';
					$h .= s("Prix unitaire");
					if($eSale['hasVat']) {
						$h .= ' <span class="util-annotation">'.($eSale->isUnitPriceIncluding() ? s("TTC") : $eSale->getTaxes()).'</span>';
					}
				$h .= '</div>';
				$h .= '<div class="items-products-number">'.s("Quantité").'</div>';
				if($hasPrice) {
					$h .= '<div class="items-products-price">';
						$h .= s("Montant total");
						if($eSale['hasVat']) {
							$h .= ' <span class="util-annotation">'.$eSale->getTaxes().'</span>';
						}
					$h .= '</div>';
				}
				if($hasStock) {
					$h .= '<div class="items-products-stock">';
						$h .= s("Stock");
					$h .= '</div>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de saisie. Pliée, elle ne porte que la case, la vignette, le nom et le prix lu : ses
	 * champs sont dans un gabarit que `Item.selectProduct()` recopie au coche, et le contenu d'un
	 * `<template>` n'appartient à aucun formulaire, donc une ligne jamais cochée ne poste rien.
	 */
	protected function getCreateLine(
		\util\FormUi $form,
		Sale $eSale, \product\Product|Item $eReference, \product\Product $eProduct, Item $eItem, ?float $vatRate,
		array $attributes,
		bool $hasPackaging, bool $hasPrice, bool $hasStock,
		bool $folded = FALSE
	): string {

		$class = 'item-create-product items-products items-products-'.$eSale['type'].' item-write';

		if($folded) {
			$class .= ' items-products-folded';
		}

		$h = '<div class="'.$class.'" '.self::getCreateSearch($eSale['type'], $eProduct, $eItem).($folded ? ' '.$this->getCreateSaleSearch($eSale, $eProduct, $eItem) : '').'>';

			$h .= '<label class="items-products-select">';
				if($folded === FALSE) {
					$h .= $this->getCreateHidden($form, $eSale, $eReference, $eProduct, $eItem, $vatRate);
				}
				$h .= $form->inputCheckbox('product['.$eReference['id'].']', $eProduct->empty() ? NULL : $eProduct['id'], $attributes);
			$h .= '</label>';
			$h .= '<label for="'.$attributes['id'].'">';
				if($eProduct->notEmpty()) {
					$h .= \product\ProductUi::getVignette($eProduct, '3rem');
				}
			$h .= '</label>';
			$h .= '<label class="items-products-info text-break" for="'.$attributes['id'].'" data-wrapper="product['.$eReference['id'].']">';
				if($eProduct->notEmpty()) {
					$h .= \product\ProductUi::getInfos($eProduct, includeUnit: TRUE, link: FALSE, withPrincipal: TRUE);
					$h .= ItemUi::getGrid($eItem);
				} else if($eItem->notEmpty()) {
					$h .= encode($eItem['name']);
				}
			$h .= '</label>';

			if($folded) {

				$h .= $this->getCreateRead($eSale, $eProduct, $eItem, $hasPackaging, $hasPrice, $hasStock);

				$fields = $this->getCreateHidden($form, $eSale, $eReference, $eProduct, $eItem, $vatRate);
				$fields .= $this->getCreateFields($form, $eSale, $eReference, $eProduct, $eItem, $hasPackaging, $hasPrice, $hasStock);

				if($attributes['checked'] ?? FALSE) {
					$h .= $fields;
				} else {
					$h .= '<template>'.$fields.'</template>';
				}

			} else {
				$h .= $this->getCreateFields($form, $eSale, $eReference, $eProduct, $eItem, $hasPackaging, $hasPrice, $hasStock, FALSE);
			}

		$h .= '</div>';

		return $h;

	}

	public function getCreateHidden(\util\FormUi $form, Sale $eSale, \product\Product|Item $eReference, \product\Product $eProduct, Item $eItem, ?float $vatRate): string {

		$eElement = $eItem->exists() ? $eItem : $eReference;

		$h = $form->hidden('name['.$eReference['id'].']', $eElement['name']);
		$h .= $form->hidden('unit['.$eReference['id'].']', $eElement['unit']);
		$h .= $form->hidden('organic['.$eReference['id'].']', $eElement['organic']);
		$h .= $form->hidden('qualities['.$eReference['id'].']', $eElement['qualities']);

		$locked = ($eElement instanceof Item) ? self::getLocked($eElement) : Item::PRICE;
		$h .= $form->hidden('locked['.$eReference['id'].']', $locked);

		if($eProduct->empty()) {
			$h .= $form->hidden('nature['.$eReference['id'].']', $eItem['nature']);
		}

		if($eSale['type'] == Customer::PRIVATE) {
			$h .= $form->hidden('packaging['.$eReference['id'].']', '');
		}

		if($eSale['hasVat']) {
			$h .= $form->hidden('vatRate['.$eReference['id'].']', $vatRate);
		}

		if(
			$eSale->isMarketSale() and
			$eReference instanceof Item
		) {
			$h .= $form->hidden('parent['.$eReference['id'].']', $eReference['parent']);
		}

		return $h;

	}

	protected function getCreateFields(
		\util\FormUi $form,
		Sale $eSale, \product\Product|Item $eReference, \product\Product $eProduct, Item $eItem,
		bool $hasPackaging, bool $hasPrice, bool $hasStock
	): string {

		$h = '<div class="items-products-fields">';

			if($hasPackaging) {

				$h .= '<div class="items-products-packaging" data-wrapper="packaging['.$eReference['id'].']">';
					$h .= '<h4>'.s("Colisage").'</h4>';
					$h .= self::getPackagingField($form, 'packaging['.$eReference['id'].']', $eItem);
				$h .= '</div>';


			}
			$h .= '<div class="items-products-unit-price" data-wrapper="unitPrice['.$eReference['id'].']">';

				$h .= '<h4>'.s("Prix unitaire").'</h4>';
				$h .= $form->dynamicField($eItem, 'unitPrice['.$eReference['id'].']*');

			$h .= '</div>';

			$h .= '<div class="items-products-number" data-wrapper="number['.$eReference['id'].']">';
				$h .= '<h4>'.s("Quantité").'</h4>';
				$h .= $form->dynamicField($eItem, $eSale->isMarket() ? 'number['.$eReference['id'].']' : 'number['.$eReference['id'].']*');
			$h .= '</div>';

			if($hasPrice) {
				$h .= '<div class="items-products-price" data-wrapper="price['.$eReference['id'].']">';
					$h .= '<h4>'.s("Montant total").'</h4>';
					// Sous un prix unitaire toutes taxes comprises, le montant reste dans la base de la vente : il la dit
					$h .= $form->dynamicField($eItem, 'price['.$eReference['id'].']*', function(\PropertyDescriber $d) use($eItem, $eSale) {
						$d->unit = $eItem->isUnitPriceIncluding() ? '€ '.$eSale->getTaxes() : s("€");
					});
				$h .= '</div>';
			}

			if($hasStock) {
				$h .= '<div class="items-products-stock">';
					if($eProduct->acceptStock()) {
						$h .= '<h4>'.s("Stock").'</h4>';
						$h .= '<div>';
							$h .= \product\StockUi::getExpired($eProduct);
							$h .= \product\StockUi::link($eProduct);
						$h .= '</div>';
					}
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La cellule lue d'une ligne pliée. Elle reprend les colonnes de l'en-tête, vides quand il n'y a
	 * rien à lire : chaque ligne est sa propre grille, et sans elles le prix quitterait la colonne
	 * « Prix unitaire ». `Item.writeReadPrice()` réécrit le prix quand le catalogue choisi change, et
	 * lit l'unité dans `data-unit` : un produit sans prix de base peut en recevoir un du catalogue.
	 */
	protected function getCreateRead(Sale $eSale, \product\Product $eProduct, Item $eItem, bool $hasPackaging, bool $hasPrice, bool $hasStock): string {

		$h = '<div class="items-products-fields items-products-read">';

			if($hasPackaging) {
				$h .= '<div class="items-products-packaging">';
					if($eItem['packaging'] !== NULL) {
						$h .= s("Colis de {value}", \product\UnitUi::getValue($eItem['packaging'], $eItem['unit'], short: TRUE));
					}
				$h .= '</div>';
			}

			$h .= $this->getCreateReadPrice($eSale, $eProduct, $eItem);

			$h .= '<div class="items-products-number"></div>';

			if($hasPrice) {
				$h .= '<div class="items-products-price"></div>';
			}

			if($hasStock) {
				$h .= '<div class="items-products-stock">';
					if($eProduct->acceptStock()) {
						$h .= \product\StockUi::getExpired($eProduct);
						$h .= \product\StockUi::link($eProduct);
					}
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le prix lu d'une ligne pliée, que l'étal reprend sur ses cartes.
	 */
	public function getCreateReadPrice(Sale $eSale, \product\Product $eProduct, Item $eItem): string {

		$unitText = \product\UnitUi::getBy($eItem['unit'], short: TRUE);

		$h = '<div class="items-products-unit-price" data-unit="'.encode($unitText).'">';
			if($eItem['unitPrice'] !== NULL) {

				$unit = ($unitText !== '') ? ' <span class="util-annotation">'.$unitText.'</span>' : '';

				$h .= '<div class="items-products-unit-price-value">';
					if($eItem['unitPriceInitial'] !== NULL) {
						// L'ancien prix est déjà réduit : son unité ne l'est pas une seconde fois, sous --font-size-floor
						$h .= new \product\PriceUi()->priceWithoutDiscount(self::getUnitPriceDisplayed($eItem, $eItem['unitPriceInitial']), unit: ($unitText !== '') ? ' '.$unitText : '');
					}
					$h .= \util\TextUi::money(self::getUnitPriceDisplayed($eItem, $eItem['unitPrice'])).$unit;
					if(self::getCreatePriceSteps($eSale['type'], $eProduct, $eItem)) {
						$h .= ' '.\Asset::icon('graph-down-arrow');
					}
				$h .= '</div>';

			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les cases de retour d'une espèce, ou d'un produit sans espèce, de la plus ancienne composition à la plus récente. La tête de leur colonne en
	 * date les deux bouts (`getReturnDates()`) ; au téléphone, où la tête disparait, la ligne les porte elle-même.
	 * Une espèce absente de ces compositions n'a pas de cases, toutes vides, mais la date de sa dernière composition,
	 * ou « jamais », sur une seule ligne (retour du 2026-12-05).
	 *
	 * Une case pleine est le rond `util-dot` à la couleur de l'espèce, comme sa colonne dans le graphique de la
	 * synthèse, et à l'indigo de la commercialisation pour un produit sans espèce, celui d'une semaine servie dans
	 * la grille de l'année : le gris se lisait comme une absence. Chaque case dit au survol sa composition et ce
	 * qu'elle suit, l'espèce ou le produit sans espèce (retours du 2026-12-06).
	 */
	public static function getReturnBoxes(array $return): string {

		$h = '<div class="items-products-return-boxes">';

			if(in_array(TRUE, $return['in'], TRUE)) {

				$h .= '<div class="items-products-return-cubes">';
					$h .= '<span class="items-products-return-first util-table-stack-card-only">'.self::getReturnDate(first($return['dates'])).'</span>';
					$color = $return['color'] ?? 'var(--commercialisation)';
					foreach($return['in'] as $position => $in) {
						$date = \util\DateUi::numeric($return['dates'][$position], \util\DateUi::DAY_MONTH);
						$h .= $in ?
							'<span class="items-products-return-cube util-dot util-tooltip is-in" style="--util-dot: '.encode($color).'; --util-tooltip: '.encode($color).'; --util-tooltip-ink: '.\util\ColorUi::getTextOnColor($color).'" data-tooltip="'.s("Composition du {date} avec {name}", ['date' => $date, 'name' => encode($return['name'])]).'"></span>' :
							'<span class="items-products-return-cube util-tooltip" data-tooltip="'.s("Composition du {date} sans {name}", ['date' => $date, 'name' => encode($return['name'])]).'"></span>';
					}
					if(count($return['dates']) > 1) {
						$h .= '<b class="util-table-stack-card-only">'.self::getReturnDate(last($return['dates'])).'</b>';
					}
				$h .= '</div>';

			} else if($return['last'] === NULL) {
				$h .= '<span>'.s("jamais").'</span>';
			} else {
				$h .= '<span>'.s("dernière le {value}", \util\DateUi::numeric($return['last'], $return['lastDistant'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH)).'</span>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête de la colonne des cases : la plus ancienne composition au bord gauche, la plus récente au bord droit et en
	 * gras, au-dessus de la case qui lui revient (retour du 2026-12-05).
	 */
	public static function getReturnDates(array $dates): string {

		$h = '<div class="items-products-return-dates">';
			$h .= '<span>'.self::getReturnDate(first($dates)).'</span>';
			if(count($dates) > 1) {
				$h .= '<b>'.self::getReturnDate(last($dates)).'</b>';
			}
		$h .= '</div>';

		return $h;

	}

	protected static function getReturnDate(string $date): string {
		return \util\DateUi::numeric($date, \util\DateUi::DAY_MONTH);
	}

	public static function getProductState(Sale $eSale, \product\Product $eProduct): string {

		if($eProduct['status'] !== \product\Product::ACTIVE) {
			$state = \product\ProductUi::p('status')->values[$eProduct['status']];
		} else if($eProduct[$eSale['type']] === FALSE) {
			$state = match($eSale['type']) {
				Customer::PRIVATE => s("Non vendu aux particuliers"),
				Customer::PRO => s("Non vendu aux professionnels"),
			};
		} else {
			return '';
		}

		// badge-long : sur la carte de l'étal, l'état passe à la ligne au lieu de déborder
		return '<div><span class="badge badge-long">'.$state.'</span></div>';

	}

	public static function getCreateSearch(string $type, \product\Product $eProduct, Item $eItem = new Item()): string {

		if($eItem->notEmpty()) {

			$eItem->expects(['grid']);

			$searchName = $eItem['name'];

			$unitPrice = $eItem['unitPrice'];
			$unitPriceInitial = $eItem['unitPriceInitial'];

			$grid = $eItem['grid']->notEmpty();

		} else if($eProduct->notEmpty()) {

			$searchName = $eProduct['name'].' '.$eProduct['name'].' '.$eProduct['variety'];

			if($eProduct['variantOf']->notEmpty()) {
				$searchName .= ' '.$eProduct['variantOf']['name'];
			}

			$unitPrice = $eProduct[$type.'Price'];
			$unitPriceInitial = $eProduct[$type.'PriceInitial'];

			$grid = FALSE;

		} else {
			return '';
		}

		$priceSteps = self::getCreatePriceSteps($type, $eProduct, $eItem);

		$string = '';

 		if($eProduct->notEmpty()) {
			$string .= 'data-product="'.$eProduct['id'].'" ';
		}

		$string .= 'data-unit-price-grid="'.($grid ? 1 : 0).'" data-unit-price="'.$unitPrice.'" data-unit-price-initial="'.$unitPriceInitial.'" data-name="'.toFqn($searchName).'"';

		if($priceSteps) {
			$string .= ' data-price-steps="'.encode(json_encode($priceSteps)).'"';
		}

		return $string;

	}

	protected static function getCreatePriceSteps(string $type, \product\Product $eProduct, Item $eItem): array {

		if($eItem->notEmpty()) {

			// Les paliers viennent du produit, jamais de la ligne proposée : c'est le barème courant
			// qui vaut. Une grille de prix personnalisée porte toute la politique de prix de ce
			// client : si elle a des paliers ce sont les siens, sinon il n'y en a pas, et ceux du
			// produit ne reviennent jamais.
			//
			// La grille est ici posée par `item.p.php`, qui la calcule pour la ligne proposée. Sur une
			// ligne déjà enregistrée, c'est `GridLib::applyPriceStepsByCustomer()` qui pose le barème,
			// et `getPriceSteps()` qui le lit.
			if($eItem['grid']->notEmpty()) {
				return $eItem['grid']['priceSteps'];
			} else if($eProduct->empty()) {
				return [];
			} else {
				return $eProduct[$type.'PriceSteps'];
			}

		} else if($eProduct->notEmpty()) {
			return $eProduct[$type.'PriceSteps'];
		} else {
			return [];
		}

	}

	public function getCreateSaleSearch(Sale $eSale, \product\Product $eProduct, Item $eItem): string {

		$why = [];

		if($eProduct['plant']->notEmpty()) {
			$why[] = [toFqn($eProduct['plant']['name']), s("espèce {value}", $eProduct['plant']['name'])];
		}

		if(
			$eProduct['category']->notEmpty() and
			$eSale['cCategory']->offsetExists($eProduct['category']['id'])
		) {
			$name = $eSale['cCategory'][$eProduct['category']['id']]['name'];
			$why[] = [toFqn($name), s("catégorie {value}", $name)];
		}

		if($eProduct['reference'] !== NULL) {
			$why[] = [toFqn($eProduct['reference']), s("référence {value}", $eProduct['reference'])];
		}

		$string = ($eProduct['soldDays'] === NULL) ? '' : 'data-sold-days="'.$eProduct['soldDays'].'"';

		if($why) {
			$string .= ' data-search="'.implode('-', array_column($why, 0)).'" data-why="'.encode(json_encode($why)).'"';
		}

		return $string;

	}

	/**
	 * Les paliers de remise sur volume du produit d'une ligne de vente.
	 *
	 * Une grille de prix personnalisée n'a pas à être interrogée ici, contrairement à la boutique :
	 * le prix d'une ligne est déjà résolu, et la caisse ne réécrit que si le prix appliqué est encore
	 * une valeur de la table. Un prix de grille n'en est pas une, il ne bouge donc pas.
	 */
	/**
	 * Le barème qui s'applique à cette ligne, posé par `GridLib::applyPriceStepsByCustomer()`.
	 *
	 * L'UI reçoit, elle ne va pas chercher : savoir si ce client a une grille sur ce produit est une
	 * requête, et elle se fait une fois pour toute la vente dans la page.
	 */
	public static function getPriceSteps(Item $eItem): array {

		$eItem->expects(['priceSteps']);

		return $eItem['priceSteps'];

	}

	public function selectBySale(Sale $eSale): \Panel {

		$eSale->expects(['structure']);

		$form = new \util\FormUi();

		$eItem = new Item([
			'structure' => $eSale['structure'],
			'sale' => $eSale,
		]);

		$h = $form->openAjax('/selling/item:create', ['method' => 'get']);

			$h .= $form->hidden('sale', $eSale['id']);

			$h .= $form->group(
				s("À partir d'un produit"),
				$form->dynamicField($eItem, 'product', function($d) {
					$d->attributes = [
						'data-autocomplete-select' => 'submit'
					];
				}),
				['class' => 'form-group-highlight']
			);

			$h .= $this->getCreateArticle($eSale);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-item-create',
			title: s("Ajouter un article"),
			subTitle: SaleUi::getPanelHeader($eSale),
			body: $h
		);

	}

	public function createBySale(Sale $eSale, Item $eItem): \Panel {

		$eSale->expects(['structure']);

		$eProduct = $eItem['product'];
		$buttonPersonnalize = '';

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/item:doCreateCollection', ['onrender' => 'this.qs("[name^=\'number\']").focus()']);

			$h .= $form->hidden('sale', $eSale['id']);

			if($eProduct->notEmpty()) {

				$h .= '<div class="item-write" '.self::getCreateSearch($eSale['type'], $eProduct, $eItem).'>';

					$grid = ItemUi::getGrid($eItem);

					if($grid) {
						$h .= $grid;
						$h .= '<br/>';
					}

					$h .= $form->group(
						s("Produit"),
						\product\ProductUi::getVignette($eProduct, '3rem').'  '.\product\ProductUi::link($eProduct, TRUE, withPrincipal: TRUE)
					);

					$h .= new \structure\StructureUi()->getMarksFields($form, $eItem, '[0]');

					$h .= $form->hidden('product[0]', $eProduct['id']);
					$h .= $form->hidden('unit[0]', $eProduct['unit']);
					$h .= $form->hidden('locked[0]', Item::PRICE);

					if($eItem['sale']['hasVat']) {
						$h .= $form->hidden('vatRate[0]', \product\ProductSetting::getVatRate($eSale['structure'], $eProduct['vat']));
						$h .= $form->group(
							s("Taux de TVA"),
							$form->fake(\product\ProductUi::getVatRate($eSale['structure'], $eProduct['vat'], asText: TRUE))
						);
					}

					if($eItem['sale']['type'] === Customer::PRO) {
						$h .= self::getPackagingGroup($form, 'packaging[0]', $eItem);
					} else {
						$h .= $form->hidden('packaging[0]', '');
					}

					$h .= $form->dynamicGroups($eItem, $eItem['sale']->isMarket() ?
						($eItem['sale']['preparationStatus'] !== Sale::SELLING ? ['unitPrice[0]*', 'number[0]'] : ['unitPrice[0]*']) :
						['unitPrice[0]*', 'number[0]*', 'price[0]*']);

				$h .= '</div>';

			} else {

				$h .= '<div class="item-write">';

					$h .= '<div class="util-block-info">';
						$h .= s("Les articles ajoutés sans référence de produit n'apparaissent pas dans la liste des commandes à préparer.");
						$h .= ' '.s("Pour plus de commodité et faciliter la gestion de votre gamme, si cet article est amené à être vendu fréquemment, vous devriez l'<link>enregistrer au préalable comme un produit</link>.", ['link' => '<a href="/product/product:create?structure='.$eItem['sale']['structure']['id'].'">']);
					$h .= '</div>';

					$h .= $form->hidden('product[0]', '');
					$h .= $form->hidden('locked[0]', Item::PRICE);
					$h .= $form->hidden('nature[0]', $eItem['nature']);

					$h .= $form->group(
						s("Nature"),
						'<b>'.self::p('nature')->values[$eItem['nature']].'</b>'
					);

					$h .= $form->dynamicGroup($eItem, 'name[0]*');

					if($eItem['nature'] === Item::GOOD) {

						$h .= new \structure\StructureUi()->getMarksFields($form, $eItem, '[0]');

						if($eItem['sale']['type'] === Customer::PRO) {
							$eItem['unit'] = new \product\Unit();
							$h .= self::getPackagingGroup($form, 'packaging[0]', $eItem);
						} else {
							$h .= $form->hidden('packaging[0]', '');
						}

					}

					$h .= $form->dynamicGroups($eItem, $eItem['sale']->isMarket() ?
						($eItem['sale']['preparationStatus'] !== Sale::SELLING ? ['unit[0]', 'unitPrice[0]*', 'number[0]'] : ['unit[0]', 'unitPrice[0]*']) :
						['unit[0]', 'unitPrice[0]*', 'number[0]*', 'price[0]*']);

					if($eItem['sale']['hasVat']) {
						$h .= $form->group(
							self::p('vatRate')->label,
							$form->select('vatRate[0]', SaleUi::getVatRates($eItem['structure']), $eItem['vatRate'], $eItem->isUnitPriceIncluding() ? ['data-price-input-vat-rate' => TRUE] : [])
						);
					}

					if(
						$eSale['structure']->hasAccounting() and
						$eSale['structure']->isCashReceipts($eSale['deliveredAt']) === FALSE
					) {
						$h .= $form->dynamicGroup($eItem, 'accountNumber[0]',  function($d) use($form) {
							$d->group['class'] = 'hide';
							// Le refus de buildIndex() porte le nom indexé, que le describer remplacerait par `accountNumber`
							$d->wrapper = 'accountNumber[0]';
						});
						$buttonPersonnalize = '<a onclick="Item.showAccountingField(this);" class="btn btn-outline-accounting">'.s("Personnaliser pour la comptabilité").'</a>';
					}

				$h .= '</div>';

			}

			$h .= $form->group(
				content: '<div class="flex-justify-space-between">'.$form->submit(s("Ajouter")).$buttonPersonnalize.'</div>'
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-item-create',
			title: $eProduct->notEmpty() ?
				s("Ajouter un produit") :
				s("Ajouter un article"),
			subTitle: SaleUi::getPanelHeader($eSale),
			body: $h
		);

	}

	public function update(Item $eItem): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$priceSteps = self::getPriceSteps($eItem);

		$h .= $form->openAjax('/selling/item:doUpdate', [
			'class' => 'item-write',
			'onrender' => 'SellingKeypad.init(this)',
			'data-unit-price' => $eItem['unitPriceInitial'] ?? $eItem['unitPrice'],
			'data-price-steps' => $priceSteps ? json_encode($priceSteps) : NULL,
		]);

			$h .= $form->hidden('id', $eItem['id']);
			$h .= $form->hidden('locked', self::getLocked($eItem));

			if($eItem['product']->notEmpty()) {
				$h .= $form->group(
					self::p('product')->label,
					\product\ProductUi::getVignette($eItem['product'], '3rem').'  '.ItemUi::getInfos($eItem)
				);
			}

			$h .= $form->group(
				s("Nature"),
				'<b>'.self::p('nature')->values[$eItem['nature']].'</b>'
			);

			$h .= $form->dynamicGroups($eItem, ['name', 'additional']);

			if($eItem['nature'] === Item::GOOD) {

				$h .= $form->dynamicGroup($eItem, 'origin');
				$h .= new \structure\StructureUi()->getMarksFields($form, $eItem);

			}

			// Les cases du pavé, sans ses touches : le colisage d'un bien vendu à un professionnel et Vendu, le prix unitaire
			// et le prix remisé, le montant, sauf au marché
			$h .= $form->group(
				s("Quantité et prix"),
				new KeypadUi()->getFields($form, $eItem['sale'], $eItem, NULL, 'SellingKeypad',
					withPackaging: ($eItem['nature'] === Item::GOOD and $eItem['sale']->isPro()),
					withPrice: ($eItem['sale']->isMarket() === FALSE),
					showDiscountLink: TRUE,
					priceSteps: $priceSteps
				),
				// Chaque case porte le libellé et l'erreur de son champ
				['for' => FALSE]
			);

			if($eItem['sale']['hasVat']) {
				$h .= $form->dynamicGroup($eItem, 'vatRate');
				$h .= $form->dynamicGroup($eItem, 'vatCode', function($d) use ($eItem) {
					$d->required = TRUE;
					unset($d->values[Item::Z]); // Ce code de TVA n'est pas utilisé en France, cf. norme afnor XP Z12-012
					unset($d->values[Item::O]);
				});
			}

			if(
				$eItem['structure']->hasAccounting() and
				$eItem->acceptWriteAccounting() and
				$eItem->acceptUpdateAccounting()
			) {
				$h .= '<br /><h3><span class="badge badge-accounting">'.s("Comptabilité").'</span></h3>';
					$h .= '<div class="util-block">'.$form->dynamicGroup($eItem, 'accountNumber').'</div>';
			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-item-update',
			title: s("Modifier un article"),
			body: $h
		);

	}

	public static function getPackagingGroup(\util\FormUi $form, string $name, Item $eItem): string {

		$h = $form->group(
			self::p('packaging')->label,
			self::getPackagingField($form, $name, $eItem)
		);

		return $h;

	}

	public static function getPackagingField(\util\FormUi $form, string $name, Item $eItem): string {

		$eItem->expects(['unit']);

		$field = '<div class="item-write-packaging">';
			$field .= $form->inputGroup(
				$form->dynamicField($eItem, $name).
				$form->unit(\product\UnitUi::getSingular($eItem['unit']->empty() ? 'empty' : $eItem['unit'], short: $eItem['unitShort'] ?? FALSE))
			);
			$field .= '<a onclick="Item.removePackaging(this)" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('trash').'</a>';
		$field .= '</div>';

		$h = '<div class="item-write-packaging-field '.($eItem['packaging'] ? '' : 'hide').'">'.$field.'</div>';
		$h .= '<div class="item-write-packaging-link  '.($eItem['packaging'] ? 'hide' : '').'">'.\Asset::icon('plus-circle').' <a onclick="Item.addPackaging(this)">'.s("Définir un colisage").'</a></div>';

		return $h;

	}

	public static function getGrid(Item $eItem): string {

		if(
			$eItem->exists() === FALSE and
			$eItem['grid']->notEmpty()
		) {

			$h = '<div class="util-annotation">';

				$h .= \Asset::icon('info-circle').' ';

				if($eItem['grid']['customer']->notEmpty()) {
					$h .= s("Prix personnalisé appliqué");
				} else {
					$h .= s("Prix {value} appliqué", CustomerGroupUi::link($eItem['grid']['group']));
				}

			$h .= '</div>';

			return $h;

		} else {
			return '';
		}

	}

	public function updateAccountNumber(\structure\Structure $eStructure, \Collection $cItem): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/item:doUpdateAccountNumberCollection', ['id' => 'item-update-account-number']);

		$h .= $form->hidden('structure', $eStructure['id']);
		$h .= $form->group(
			s("Numéro de compte"),
			$form->dynamicField(new Item(['structure' => $eStructure, 'account' => new \account\Account(), 'accountNumber' => NULL]), 'accountNumber'),
		);

		foreach($cItem as $eItem) {
			$h .= $form->hidden('ids[]', $eItem['id']);
		}

		$h .= $form->submit(s("Enregistrer"));

		$h .= $form->close();

		if($cItem->count() > 1) {
			$title = s("Numéro de compte des articles sélectionnés");
		} else {
			$title = s("Numéro de compte de l'article {value}", encode($cItem->first()['name']));
		}

		return new \Panel(
			id: 'panel-item-update-account-number',
			title: $title.'<h3><span class="badge badge-accounting">'.s("Comptabilité").'</span></h3>',
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Item::model()->describer($property, [
			'name' => s("Désignation"),
			'additional' => s("Complément d'information"),
			'nature' => s("Nature de la prestation"),
			'origin' => s("Origine"),
			'product' => s("Produit"),
			'packaging' => s("Colisage"),
			'unit' => s("Unité de vente"),
			'unitPrice' => s("Prix unitaire"),
			'unitPriceDiscount' => s("Prix remisé"),
			'price' => s("Montant"),
			'number' => s("Quantité"),
			'vatRate' => s("Taux de TVA"),
			'accountNumber' => s("Numéro de compte"),
			'vatCode' => s("Code de TVA"),
		]);

		switch($property) {

			case 'product' :
				$d->autocompleteBody = function(\util\FormUi $form, Item $e) {
					$e->expects([
						'structure',
						'sale' => ['type', 'profile']
					]);
					return [
						'structure' => $e['structure']['id'],
						'type' => $e['sale']['type'],
						'withComposition' => ($e['sale']['profile'] !== Sale::COMPOSITION),
					];
				};
				new \product\ProductUi()->query($d);
				break;

			case 'nature' :
				$d->values = [
					Item::GOOD => s("Livraison de bien"),
					Item::SERVICE => s("Prestation de service"),
				];
				break;

			case 'origin' :
				$d->attributes = [
					'placeholder' => s("Ex. : Producteur d'à côté (63)"),
				];
				break;

			case 'additional' :
				$d->placeholder = s("Ex. : calibrage, lot, version...");
				break;

			case 'organic' :
				$d->field = 'select';
				$d->values = \product\ProductUi::getOrganic();
				break;

			case 'qualities' :
				$d->values = \product\ProductUi::getQualitiesLabels();
				$d->field = fn(\util\FormUi $form, Item $e) => $form->checkboxes('qualities[]', $d->values, $e['qualities'] ?? [], ['all' => FALSE, 'columns' => 3]);
				break;

			case 'packaging' :
				$d->attributes = function(\util\FormUi $form, Item $eItem) use($property) {

					if($eItem['sale']->isMarket()) {
						return [];
					} else {
						return [
							'oninput' => 'Item.recalculateLock(this)',
							'onclick' => 'this.select()'
						];

					}

				};
				break;

			case 'number' :
				self::applyLocking($d, Item::NUMBER);

				$d->unit = fn(\util\FormUi $form, Item $eItem) => self::getNumberUnit($eItem);
				break;

			case 'unit' :
				$d->values = fn(Item $e) => isset($e['cUnit']) ? \product\UnitUi::getField($e['cUnit']) : $e->expects(['cUnit']);
				$d->attributes = ['group' => TRUE];
				$d->placeholder = s("&lt; Non applicable &gt;");
				break;

			case 'unitPrice' :
				self::applyLocking($d, Item::UNIT_PRICE);

				$d->unit = fn(\util\FormUi $form, Item $e) => ItemUi::getUnitPriceUnit($e);

				$d->default = fn(Item $e) => ItemUi::getUnitPriceDisplayed($e, $e['unitPriceInitial'] ?? $e['unitPrice']) ?? '';

				// Le verrou d'`applyLocking()` reste : sans sa classe `disabled`, le cadenas posé sur le prix unitaire ne le
				// tiendrait pas, et le calcul le réécrirait
				$attributes = $d->attributes;

				$d->attributes = fn(\util\FormUi $form, Item $e) => [
					'step' => 0.0001,
					'onfocus' => 'this.select()',
					'oninput' => 'Item.recalculateLock(this)'
				] + ItemUi::getUnitPriceAttributes($e) + $attributes($form, $e);

				$d->wrapper = fn() => $d->name.' '.str_replace('unitPrice', 'unitPriceDiscount', $d->name);

				$d->after = function(\util\FormUi $form, Item $e) use ($d) {

					$unit = ItemUi::getUnitPriceUnit($e);

					$unitPriceDiscount = ($e['unitPriceInitial'] ?? NULL) !== NULL ? $e['unitPrice'] : NULL;

					// Un prix remisé à 0 € reste une remise à afficher
					$hasDiscountPrice = ($unitPriceDiscount !== NULL);

					$identifier = $e['id'] ?? $e['product']['id'] ?? 0;

					$h = '';

					if($e->isUnitPriceIncluding()) {
						$h .= new \product\PriceUi()->getIncludingInfo($e['unitPriceInitial'] ?? $e['unitPrice']);
						$h .= $form->hidden(str_replace('unitPrice', 'unitPriceInput', $d->name), \product\Configuration::INCLUDING);
					}

					// Un prix unitaire verrouillé, que le calcul écrit, ne prend pas de remise (`Item.setLock()`)
					$attributesDiscount = (self::getLockedShown($e) === Item::UNIT_PRICE) ? ['class' => 'btn btn-xs btn-outline-primary disabled'] : [];

					$h .= new \product\PriceUi()->getDiscountAction($identifier, hasDiscountPrice: $hasDiscountPrice, onHide: 'function (link) { Item.recalculateDiscount(link); }', attributes: $attributesDiscount, fromSteps: $e['priceStepApplied']);

					$discount = (
						$form->addon(\Asset::icon('tags')).
						$form->number(str_replace('unitPrice', 'unitPriceDiscount', $d->name), ItemUi::getUnitPriceDisplayed($e, $unitPriceDiscount) ?? '', [
							'step' => 0.0001,
							'oninput' => 'Item.recalculateLock(this)'
						] + ItemUi::getUnitPriceAttributes($e)).
						$form->unit($unit).
						$form->addon(new \product\PriceUi()->getDiscountTrashAddon($identifier, 'Item.recalculateDiscount(this);'))
					);

					// Le hors taxes du prix remisé se replie avec son champ
					if($e->isUnitPriceIncluding()) {
						$h .= '<div class="'.($hasDiscountPrice ? '' : 'hide').'" data-price-discount="field" data-price-discount-reference="'.$identifier.'" data-wrapper="unitPriceDiscount">';
							$h .= $form->inputGroup($discount);
							$h .= new \product\PriceUi()->getIncludingInfo($unitPriceDiscount);
						$h .= '</div>';
					} else {
						$h .= $form->inputGroup($discount, ['class' => ($hasDiscountPrice ? '' : ' hide'), 'data-price-discount' => 'field', 'data-price-discount-reference' => $identifier, 'data-wrapper' => 'unitPriceDiscount']);
					}

					return $h;

				};
				break;

			case 'vatRate' :
				$d->unit = s("%");
				$d->attributes = fn(\util\FormUi $form, Item $e) => $e->isUnitPriceIncluding() ? ['data-price-input-vat-rate' => TRUE] : [];
				$d->quickTitle = fn(Item $e) => $e['name'];
				break;

			case 'vatCode' :
				$d->field = 'select';
				$d->values = [
					Item::S => s("Standard"),
					Item::Z => s("Taux de TVA à 0"),
					Item::E => s("Exempté de TVA"),
					Item::AE => s("Auto liquidation de TVA"),
					Item::K => s("Exonération pour livraison intracommunautaire"),
					Item::G => s("Exempté de TVA pour Export hors UE"),
					Item::O => s("Hors du périmètre d'application de la TVA"),
				];
				break;

			case 'price' :
				self::applyLocking($d, Item::PRICE);

				$d->unit = fn(\util\FormUi $form, Item $eItem) => s("€ {taxes}", ['taxes' => $eItem['sale']->getTaxes()]);
				break;

			case 'accountNumber':
				$d->wrapper = 'accountNumber';

				$d->autocompleteDefault = function(Item $e) use($property) {

					if($e->exists() === FALSE or $e['accountNumber'] === NULL) {

						return new \account\Account();

					} else {

						return $e['account?']()->fetch($e['structure']);

					}
				};

				$body = [
					'classPrefixes[0]' => \account\AccountSetting::PRODUCT_ACCOUNT_CLASS,
					'classPrefixes[1]' => \account\AccountSetting::CHARGE_ACCOUNT_CLASS,
					'classPrefixes[2]' => \account\AccountSetting::THIRD_PARTY_GENERAL_CLASS,
					'classPrefixes[3]' => \account\AccountSetting::ASSET_GENERAL_CLASS,
					'breakdown' => \account\SaleBreakdownLib::SEARCH_SALE,
				];
				$d->autocompleteBody = $body;

				new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));
				break;

		}

		return $d;

	}

	/**
	 * Ce que la ligne tient pendant qu'on la saisit : le montant quand le prix se saisit toutes taxes comprises.
	 */
	public static function getLocked(Item $eItem): string {
		return $eItem->isUnitPriceIncluding() ? Item::PRICE : $eItem['locked'];
	}

	/**
	 * Le cadenas fermé à l'ouverture : une case ne se calcule qu'à partir des deux autres, et deux cases vides laissent les
	 * trois cadenas ouverts, comme en cours de saisie (`Item.relock()`). Le champ caché garde le verrou de la ligne
	 * (`getLocked()`), qu'un prix saisi toutes taxes comprises tient toujours sur le montant.
	 */
	public static function getLockedShown(Item $eItem): ?string {

		if($eItem->isUnitPriceIncluding()) {
			return Item::PRICE;
		}

		$filled = count(array_filter([$eItem['number'], $eItem['unitPrice'], $eItem['price']], fn($value) => $value !== NULL));

		return ($filled >= 2) ? $eItem['locked'] : NULL;

	}

	/**
	 * L'unité de la quantité, à côté de son champ : le colis quand la ligne en a un, que `Item.addPackaging()` et
	 * `Item.removePackaging()` échangent avec l'unité du produit.
	 */
	public static function getNumberUnit(Item $eItem): string {

		$h = '<span class="item-write-packaging-label '.($eItem['packaging'] ? '' : 'hide').'">'.s("colis").'</span>';
		$h .= '<span class="item-write-unit-label '.($eItem['packaging'] ? 'hide' : '').'">'.\product\UnitUi::getSingular($eItem['unit'], short: $eItem['unitShort'] ?? FALSE).'</span>';

		return $h;

	}

	/**
	 * La base et l'unité du prix unitaire, à côté de son champ.
	 */
	public static function getUnitPriceUnit(Item $eItem): string {

		$taxes = $eItem->isUnitPriceIncluding() ? s("TTC") : $eItem['sale']->getTaxes();

		return s("€ {taxes}", ['taxes' => $taxes]).\product\UnitUi::getBy($eItem['unit'], short: $eItem['unitShort'] ?? FALSE);

	}

	/**
	 * Un prix unitaire enregistré, dans la base où il se saisit, au taux de la ligne.
	 */
	public static function getUnitPriceDisplayed(Item $eItem, ?float $unitPrice): ?float {
		return $eItem->isUnitPriceIncluding() ? $eItem->calcUnitPriceIncludingVat($unitPrice) : $unitPrice;
	}

	public static function getUnitPriceAttributes(Item $eItem): array {
		return $eItem->isUnitPriceIncluding() ? new \product\PriceUi()->getIncludingAttributes($eItem['vatRate']) : [];
	}

	/**
	 * Le cadenas posé devant un champ de la ligne (`Item.lock()`) : ouvert, il verrouille le champ qui le suit ; fermé, il
	 * passe le verrou au montant, ou au prix unitaire s'il est celui du montant. L'étal le pose dans sa propre case, sous sa propre classe.
	 */
	public static function getLock(Item $eItem, string $property, string $class): ?string {

		if(
			$eItem->isQuick() or
			$eItem['sale']->isMarket()
		) {
			return NULL;
		}

		// Un prix saisi toutes taxes comprises tient le montant, que le serveur calcule (`Item::isUnitPriceInputIncluding()`)
		if($eItem->isUnitPriceIncluding()) {
			return ($property === Item::PRICE) ? '<span class="'.$class.' item-write-locked">'.\Asset::icon('lock-fill').'</span>' : NULL;
		}

		return '<a onclick="Item.lock(this)" data-locked="'.$property.'" class="'.$class.(self::getLockedShown($eItem) === $property ? ' item-write-locked' : '').'">'.\Asset::icon('lock-fill').\Asset::icon('unlock').'</a>';

	}

	protected static function applyLocking(\PropertyDescriber $d, string $property) {

		$d->prepend = fn(\util\FormUi $form, Item $eItem) => self::getLock($eItem, $property, 'input-group-addon');
		$d->attributes = function(\util\FormUi $form, Item $eItem) use($property) {

			if($eItem->isQuick()) {
				return [];
			}

			$attributes = [
				'oninput' => 'Item.recalculateLock(this)',
				'onclick' => 'this.select()'
			];

			if(self::getLockedShown($eItem) === $property) {
				$attributes['class'] = 'disabled';
			}

			return $attributes;

		};

	}

}
?>
