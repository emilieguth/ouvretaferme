<?php
namespace product;

class ProductUi {

	// Les deux seuls noms d'onglet qu'une redirection peut demander en ?tab= : ils sortent
	// du fichier, les trois autres ne quittent pas getTabs() et restent des littéraux.
	const TAB_VARIANTS = 'product-variants-tab';
	const TAB_GRID = 'product-grid';

	const ROW_PRODUCT = 'product';
	const ROW_FAMILY = 'family';

	const ROW_VARIANT = 'variant';

	public function __construct() {

		\Asset::css('product', 'product.css');
		\Asset::js('product', 'product.js');

	}

	public static function link(Product $eProduct, bool $newTab = FALSE, bool $withPrincipal = FALSE): string {
		return '<a href="'.self::url($eProduct).'" '.($newTab ? 'target="_blank"' : '').'>'.encode($eProduct->getName(withPrincipal: $withPrincipal)).'</a>';
	}

	/**
	 * La fiche d'une variante n'existe plus pour elle-même : cette
	 * fonction est le seul endroit qui écrit une adresse de fiche produit (24 appels dans 8
	 * fichiers), la faire pointer directement sur la famille évite un aller-retour de
	 * redirection à chacun de ces appels. `offsetExists('variantOf')` et non `expects()` : un élément
	 * délégué (`$eProduct['variantOf']` d'un autre produit, par construction toujours un
	 * principal) ne porte jamais sa propre colonne `variantOf`, et n'a pas à la porter pour
	 * qu'on sache déjà qu'il n'est pas une variante.
	 */
	public static function url(Product $eProduct): string {

		$eProduct->expects(['id']);

		if($eProduct->offsetExists('variantOf') and $eProduct['variantOf']->notEmpty()) {
			return '/produit/'.$eProduct['variantOf']['id'].'?tab='.self::TAB_VARIANTS;
		}

		return '/produit/'.$eProduct['id'];

	}

	public static function getOrganic(): array {
		return \structure\StructureUi::getOrganic();
	}

	public static function getOrganicLogo(string $organic, string $size): string {
		return \structure\StructureUi::getOrganicLogo($organic, $size);
	}

	public static function getQualitiesLabels(): array {
		return \structure\StructureUi::getQualitiesLabels() + [
			Product::IGP => s("IGP"),
			Product::AOP => s("AOP"),
			Product::STG => s("STG"),
			Product::LABEL_ROUGE => s("Label rouge"),
		];
	}

	public static function getQualitiesLogos(?\Set $qualities, string $size): string {

		if($qualities === NULL) {
			return '';
		}

		$list = '';

		foreach(Product::model()->getPropertySet('qualities') as $quality) {

			if($qualities->value($quality)) {
				$list .= self::getQualityLogo($quality, $size);
			}

		}

		return $list;

	}

	public static function getQualityLogo(int $quality, string $size): string {
		return \Asset::image('structure', Product::getQualities()[$quality].'.png', ['style' => 'height: '.$size]);
	}


	public static function getMarksLogos(\Element $e, string $size = '1em'): string {

		\Asset::css('product', 'product.css');

		$e->expects(['organic', 'qualities']);

		$marks = self::getOrganicLogo($e['organic'], $size);
		$marks .= self::getQualitiesLogos($e['qualities'], $size);

		if($marks) {
			return '<div class="product-marks-list">'.$marks.'</div>';
		} else {
			return '';
		}

	}

	public function query(\PropertyDescriber $d, bool $multiple = FALSE) {

		$d->prepend = \Asset::icon('box');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Tapez un nom de produit");
		$d->multiple = $multiple;
		$d->wrapper = 'product';

		$d->autocompleteUrl = '/product/product:query';
		$d->autocompleteResults = function(Product $e) {
			return self::getAutocomplete($e);
		};

	}

	public function getWarning(\structure\Structure $eStructure): string {

		$h = '<p class="util-empty">'.s("Avant d'aller plus loin, vous devez d'abord constituer votre gamme de produits !").'</p>';
		$h .= '<a href="'.\structure\StructureUi::urlSellingProducts($eStructure).'" class="btn btn-xl btn-primary">'.s("Ajouter un premier produit").'</a>';

		return $h;

	}

	public static function getAutocomplete(Product $eProduct, bool $withPrincipal = FALSE): array {

		\Asset::css('media', 'media.css');

		$details = self::getDetails($eProduct);

		$item = '<div class="flex-align-center">';
			$item .= self::getVignette($eProduct, '2.5rem');
			$item .= '<div>';
				$item .= $eProduct->getName('html', $withPrincipal);
				$item .= '<span style="opacity: 0.75">';
					if($eProduct['distribution'] === Product::RESALE) {
						$item .= ' <span class="badge badge-outline">';
							$item .= self::p('distribution')->shortValues[$eProduct['distribution']];
						$item .= '</span>';
					}
					if($eProduct['unit']->notEmpty()) {
						$item .= ' <span class="badge badge-outline">';
							$item .= mb_ucfirst(\product\UnitUi::getSingular($eProduct['unit']));
						$item .= '</span>';
					}
				$item .= '</span>';
				$item .= '<br/>';
				if($details) {
					$item .= '<small class="color-muted">'.implode(' | ', $details).'</small>';
				}
			$item .= '</div>';
		$item .= '</div>';

		return [
			'value' => $eProduct['id'],
			'itemHtml' => $item,
			'itemText' => $eProduct->getName(withPrincipal: $withPrincipal)
		];

	}

	/**
	 * Les résultats d'une autocomplétion, avec un intertitre au passage aux
	 * produits sans espèce.
	 *
	 * Seulement quand l'appelant a borné les espèces : ailleurs, un produit sans
	 * espèce est le cas ordinaire et l'intertitre n'apprendrait rien. Le tri les
	 * ayant déjà relégués en fin de liste, le basculement se lit sur le premier
	 * d'entre eux.
	 */
	public static function getAutocompleteResults(\Collection $cProduct, bool $withPlantTitle = FALSE, bool $withPrincipal = FALSE): array {

		$results = [];
		$titled = FALSE;

		foreach($cProduct as $eProduct) {

			if($withPlantTitle and $titled === FALSE and $eProduct['plant']->empty()) {

				$results[] = self::getAutocompleteTitle(s("Produits sans espèce"));

				$titled = TRUE;

			}

			$results[] = self::getAutocomplete($eProduct, $withPrincipal);

		}

		return $results;

	}

	public static function getAutocompleteTitle(string $title): array {

		return [
			'type' => 'title',
			'itemHtml' => '<div>'.encode($title).'</div>',
			'itemText' => $title,
		];

	}

	/**
	 * Le dernier rang d'une recherche de produits. Une recherche qui donne son champ (`$autocomplete`)
	 * reçoit le produit créé dans ce champ : le rang nomme alors ce qu'il va créer, et la création
	 * reprend le texte cherché.
	 */
	public static function getAutocompleteCreate(\structure\Structure $eStructure, string $query = '', ?string $autocomplete = NULL, bool $withComposition = TRUE): array {

		$item = \Asset::icon('plus-circle');

		if($autocomplete === NULL) {

			$item .= '<div>'.s("Ajouter un nouveau produit").'</div>';
			$link = '/product/product:create?structure='.$eStructure['id'];

		} else {

			$item .= '<div>'.(($query === '') ? s("Ajouter un nouveau produit") : s("Créer le produit « {value} »", encode($query))).'</div>';
			$link = self::urlCreateAutocomplete($eStructure, $query, $autocomplete, $withComposition);

		}

		return [
			'type' => 'link',
			'link' => $link,
			'itemHtml' => $item
		];

	}

	/**
	 * La création ouverte depuis une recherche, qui rend le produit au champ `$autocomplete`. Le
	 * paramètre ne s'appelle pas `origin` : c'est une propriété du produit, que le même formulaire
	 * poste.
	 */
	public static function urlCreateAutocomplete(\structure\Structure $eStructure, string $name, string $autocomplete, bool $withComposition): string {

		$url = '/product/product:create?structure='.$eStructure['id'].'&name='.urlencode($name).'&autocomplete='.urlencode($autocomplete);

		if($withComposition === FALSE) {
			$url .= '&withComposition=0';
		}

		return $url;

	}

	public static function getPanelHeader(Product $eProduct): string {

		return self::getVignette($eProduct, '2rem').'  '.$eProduct->getName('html');

	}

	public static function getProfileIcon(?string $profile, string $size = '2.5rem'): string {

		return '<div class="product-profile-icon" style="background-color: '.self::getProfileColor($profile).'; width: '.$size.'; height: '.$size.'; font-size: calc('.$size.' / 2)">'.self::p('profile')->icons[$profile].'</div>';

	}

	public static function getProfileDropdown(Product $eProduct, ?\Closure $destination = NULL, array $values = []): string {

		$eProduct->expects(['structure']);

		$destination ??= fn($profile) => 'href="/product/product:create?structure='.$eProduct['structure']['id'].'&profile='.$profile.'"';

		if($values === []) {
			$values = self::p('profile')->values;
		}

		$h = '<div class="dropdown-list">';

			foreach($eProduct->getWriteProfiles() as $profile) {

				if(array_key_exists($profile, $values) === FALSE) {
					continue;
				}

				if($profile === Product::SERVICE) {
					$h .= '<div class="dropdown-divider"></div>';
				}

				$h .= '<a '.$destination($profile).' class="dropdown-item dropdown-item-icon" data-profile="'.$profile.'">';
					$h .= self::getProfileIcon($profile);
					$h .= '<div>';
						$h .= '<span class="product-profile-name">'.$values[$profile].'</span>';
						if(self::p('profile')->examples[$profile]) {
							$h .= '<br/><span class="util-annotation">'.self::p('profile')->examples[$profile].'</span>';
						}
					$h .= '</div>';
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	// `--basket` est déjà la teinte de l'étape Panier d'une vente : le type Panier prend la sienne
	private static function getProfileColor(string $profile): string {

		return ($profile === Product::BASKET) ? 'var(--product-basket)' : 'var(--'.$profile.')';

	}

	public function getSearch(\structure\Structure $eStructure, \Search $search): string {

		$form = new \util\FormUi();

		$profiles = self::p('profile')->values;
		unset($profiles[Product::SHIPPING]);

		$h = '<div id="product-search" class="util-block-search '.($search->empty(['category']) ? 'hide' : '').'">';

			$h .= $form->openAjax(\structure\StructureUi::urlSellingProducts($eStructure), ['method' => 'get', 'class' => 'util-search']);
				$h .= $form->hidden('category', $search->get('category'));
				$h .= $form->searchField($form->select('profile', $profiles, $search->get('profile')), s("Type"));
				$h .= $form->searchField($form->select('distribution', self::p('distribution')->values, $search->get('distribution')), s("Distribution"));
				$h .= $form->searchField($form->text('reference', $search->get('reference'), ['placeholder' => s("Référence du produit")]), s("Référence"));
				$h .= $form->searchField($form->text('name', $search->get('name'), ['placeholder' => s("Nom du produit")]), s("Nom"));
				$h .= $form->searchField($form->text('plant', $search->get('plant')), s("Espèce"));
				$h .= $form->searchField($form->select('vat', self::getVatSearch($eStructure), $search->get('vat')), s("Taux de TVA"));

				if(
					$eStructure->hasAccounting() and
					$eStructure->isCashReceipts(\Clock::date()) === FALSE
				) {

					$accountNumber = $search->get('privateAccountNumber');
					if($search->has('privateAccountNumber')) {
						$eAccount = \account\Account::askByClass($accountNumber);
					}
					if($search->get('noAccount') === TRUE or $accountNumber === NULL) {
						$accountNumber = NULL;
						$eAccount = new \account\Account();
					}
					$h .= $form->searchField($form->dynamicField(new Product(['structure' => $eStructure, 'privateAccountNumber' => $accountNumber, 'privateAccount' => $eAccount]), 'privateAccountNumber', function($d) use($form, $eStructure, $accountNumber) {
						$d->name = 'privateAccountNumber';

						// canHaveNoAccountOption se lit en GET et reste donc dans l'URL ; le reste se
						// lit en POST et n'arrive au serveur que par le corps de la requête, que
						// l'autocomplétion remplit avec le seul autocompleteBody.
						$query = ['canHaveNoAccountOption' => TRUE];
						// Réécrit en entier, autocompleteBody passant par __set
						$d->autocompleteBody = ($d->autocompleteBody ?? []) + [
							'classPrefixes' => [\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_OTHER_ACCOUNT_CLASS],
							// Champ de recherche : un produit reste configuré sur un compte après sa désactivation
							'withInactive' => 1,
						];
						$d->autocompleteUrl = function() use ($query) {
							return \structure\StructureUi::urlConnected('/account/:query').'&'.http_build_query($query);
						};
					}), s("Numéro de compte"));


				}

				$h .= $form->searchSubmit(\structure\StructureUi::urlSellingProducts($eStructure), TRUE);
			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	public function getList(\structure\Structure $eStructure, \Collection $cProduct, array $products, \Collection $cCategory, \Search $search, ?int $page = NULL) {

		$h = '';

		if($cProduct->empty()) {

			if(
				$search->get('category')->empty() and
				$cCategory->notEmpty()
			) {
				$h .= \main\DesignUi::getCallout('info', s("Sélectionnez une catégorie pour voir les produits associés !"));
			} else {
				$h .= \main\DesignUi::getBlockEmpty(s("Il n'y a aucun produit à afficher"));
			}

			return $h;

		}

		$year = \Clock::year();
		$yearBefore = $year - 1;

		$displayStock = $cProduct->match(fn($eProduct) => $eProduct['stock'] !== NULL);
		// Le filtre « sans compte » montre les colonnes de compte pour qu'on y saisisse ce qui manque
		$displayAccounts = ($eStructure->hasAccounting() and $eStructure->isCashReceipts(\Clock::date()) === FALSE and (
			$search->get('noAccount') === TRUE or
			$cProduct->match(fn($eProduct) => (
				$eProduct['proAccountNumber'] !== NULL or
				$eProduct['privateAccountNumber'] !== NULL or
				$eProduct['profileAccountNumber']['proAccountNumber'] !== NULL or
				$eProduct['profileAccountNumber']['privateAccountNumber'] !== NULL
			))
		));

		$columns = [];

		// Les ventes de l'année ne se lisent que là où la commercialisation est installée : sans elle,
		// aucun produit ne porte eItemTotal et la colonne ne se propose pas.
		if(\structure\StructureSetting::hasCommercialisationApp()) {
			$columns[] = \structure\Member::TURNOVER;
		}

		if($displayAccounts) {
			$columns[] = \structure\Member::ACCOUNT;
		}

		$displayColumn = $eStructure->getView('viewSellingProductsColumn');

		if(in_array($displayColumn, $columns) === FALSE) {
			$displayColumn = ($columns === []) ? '' : first($columns);
		}

		if($cProduct->match(fn($eProduct) => $eProduct['variants'] > 0)) {
			\Asset::js('product', 'variant.js');
		}

		$h .= '<div class="util-overflow-md stick-md">';

		\Asset::js('main', 'listInline.js');

		$h .= '<table class="tbody-even tr-bordered product-list-table util-list-cards util-list-cards-rows util-list-cards-inline" data-batch="#batch-product">';

			$h .= '<thead>';

				$h .= '<tr>';

					$h .= '<th rowspan="2" class="td-checkbox">';
						$h .= '<label>';
							$h .= '<input type="checkbox" class="batch-all" onclick="Product.toggleSelection(this)"/>';
						$h .= '</label>';
					$h .= '</th>';

					$h .= '<th rowspan="2" class="td-vignette"></th>';
					$h .= '<th rowspan="2">'.$search->linkSort('name', s("Nom")).'</th>';
					if($displayStock) {
						$h .= '<th rowspan="2" class="text-end hide-xl-down">'.$search->linkSort('stock', s("Stock"), SORT_DESC).'</th>';
					}
					$h .= '<th rowspan="2">'.s("Unité").'</th>';
					$h .= '<th colspan="2" class="pb-0 text-center t-highlight">'.s("Prix de base").'</th>';
					if($eStructure->conf()['hasVat']) {
						$h .= '<th rowspan="2" class="text-center product-item-vat">'.s("TVA").'</th>';
					}
					if($columns !== []) {
						$h .= '<th colspan="2" class="pb-0 text-center t-highlight hide-lg-down">';

							$label = match($displayColumn) {
								\structure\Member::TURNOVER => s("Ventes"),
								\structure\Member::ACCOUNT => s("Comptes")
							};

							if(count($columns) > 1) {

								$h .= '<a class="dropdown-toggle btn btn-xs btn-outline-primary" data-dropdown="bottom-end">'.$label.'</a>';
								$h .= '<div class="dropdown-list">';
									foreach($columns as $column) {

										$description = match($column) {
											\structure\Member::TURNOVER => s("Afficher les ventes"),
											\structure\Member::ACCOUNT => s("Afficher les numéros de compte")
										};

										$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'column', $column).'" class="dropdown-item">'.$description.'</a>';

									}
								$h .= '</div>';

							} else {
								$h .= $label;
							}
						$h .= '</th>';
					}
					$h .= '<th rowspan="2" class="text-center">'.s("Activé").'</th>';
					$h .= '<th rowspan="2"></th>';
				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<th class="text-end t-highlight">'.s("Particulier").'</th>';
					$h .= '<th class="text-end t-highlight">'.s("Pro").'</th>';

					switch($displayColumn) {

						case \structure\Member::TURNOVER :
							$h .= '<th class="text-end t-highlight hide-lg-down">'.$year.'</th>';
							$h .= '<th class="text-end t-highlight product-item-year-before hide-lg-down">'.$yearBefore.'</th>';
							break;

						case \structure\Member::ACCOUNT :
							$h .= '<th class="text-end t-highlight hide-lg-down">'.s("particulier").'</th>';
							$h .= '<th class="text-end t-highlight hide-lg-down">'.s("pro").'</th>';
							break;

					}
				$h .= '</tr>';

			$h .= '</thead>';

			foreach($cProduct as $eProduct) {

				if($eProduct['variants'] > 0) {

					$cProductVariant = $eProduct['cProductVariant'];

					$h .= '<tbody id="product-family-'.$eProduct['id'].'" class="product-family tbody-group tbody-group-head'.($cProductVariant->notEmpty() ? ' product-family-open' : '').'">';
						$h .= $this->getListRow($eStructure, $eProduct, self::ROW_FAMILY, $displayStock, $displayColumn);
					$h .= '</tbody>';

					$h .= '<tbody id="product-family-'.$eProduct['id'].'-variants" class="product-family-variants tbody-group-sub">';
						$h .= $this->getListVariants($eStructure, $cProductVariant, $displayStock, $displayColumn);
					$h .= '</tbody>';

				} else {

					$h .= '<tbody>';
						$h .= $this->getListRow($eStructure, $eProduct, self::ROW_PRODUCT, $displayStock, $displayColumn);
					$h .= '</tbody>';

				}

			}

		$h .= '</table>';

		$h .= '</div>';

		if($page !== NULL) {

			$eCategorySelected = $search->get('category');
			$nProduct = ($products[$eCategorySelected->notEmpty() ? $eCategorySelected['id'] : ''] ?? 0);

			$h .= \util\TextUi::pagination($page, $nProduct / ProductLib::PAGE);

		}

		$h .= $this->getBatch($eStructure, $cCategory);

		return $h;

	}

	/** Un compte que le produit tient des réglages de précomptabilité, faute d'en avoir un. */
	protected function getAccountNumberInherited(string $accountNumber): string {
		return '<span class="color-muted">'.encode($accountNumber).'</span>';
	}

	/** Un compte pour particuliers qu'une vente pro reprend, faute de compte pour professionnels. */
	protected function getAccountNumberPrivateForPro(string $accountNumber): string {
		return '<span class="color-muted">'.\Asset::icon('magic').' '.encode($accountNumber).'</span>';
	}

	public function getListVariants(\structure\Structure $eStructure, \Collection $cProductVariant, bool $displayStock, string $displayColumn): string {

		$h = '';

		foreach($cProductVariant as $eProductVariant) {
			$h .= $this->getListRow($eStructure, $eProductVariant, self::ROW_VARIANT, $displayStock, $displayColumn);
		}

		return $h;

	}

	protected function getListRow(\structure\Structure $eStructure, Product $eProduct, string $role, bool $displayStock, string $displayColumn): string {

		$isFamily = ($role === self::ROW_FAMILY);
		$isVariant = ($role === self::ROW_VARIANT);

		$hasOwnPrice = match($role) {
			self::ROW_PRODUCT => TRUE,
			self::ROW_FAMILY => ($eProduct['priceMode'] === Product::SHARED),
			self::ROW_VARIANT => ($eProduct['variantOf']['priceMode'] !== Product::SHARED)
		};

		// La ligne tient-elle une quantité pour son compte ? Le pendant de $hasOwnPrice pour le
		// stock : le contenant d'une famille ne se vend pas et ne tient rien, chaque variante
		// suit le sien.
		$hasOwnStock = ($isFamily === FALSE);

		$quickPrice = fn(string $property, string $value) => $isFamily ? $value : $eProduct->quick($property, $value);

		$classes = match($role) {
			self::ROW_PRODUCT => '',
			self::ROW_FAMILY => 'tr-title tr-title-dashed ',
			self::ROW_VARIANT => 'tr-sub '
		};

		$h = '<tr id="product-row-'.$eProduct['id'].'"'.($isVariant ? ' data-variant-id="'.$eProduct['id'].'"' : '').' class="util-list-row '.$classes.($eProduct['status'] === Product::INACTIVE ? 'tr-disabled' : '').'">';

			$h .= '<td class="td-checkbox">';
				if($isVariant === FALSE) {
					$h .= '<label>';
						$h .= '<input type="checkbox" name="batch[]" value="'.$eProduct['id'].'" oninput="Product.changeSelection()"'.($eProduct->assertDelete() ? ' data-batch="accept-delete"' : '').'/>';
					$h .= '</label>';
				}
			$h .= '</td>';

			$h .= '<td class="td-vignette">';
				$h .= new \media\ProductVignetteUi()->getCamera($eProduct, size: $isVariant ? '2.5rem' : '3.5rem');
			$h .= '</td>';

			// Le second rendu de l'unité, sur la ligne du nom au téléphone, où sa colonne part : seule dans la carte, la
			// cellule Unité se range avec les prix, ou remonte après le logo de qualité, jamais contre le nom.
			$unitClass = 'hide-md-up';

			$h .= '<td class="product-item-name">';
				$h .= match($role) {
					self::ROW_PRODUCT => self::getInfos($eProduct, includeUnit: TRUE, unitClass: $unitClass),
					self::ROW_FAMILY => VariantUi::getListFamilyName($eProduct, $displayStock, $displayColumn),
					self::ROW_VARIANT => VariantUi::getListVariantName($eProduct, includeUnit: TRUE, unitClass: $unitClass)
				};
				if($eProduct['status'] === Product::INACTIVE) {
					$h .= self::getDisabledBadge();
				}
			$h .= '</td>';

			if($displayStock) {
				$h .= '<td class="product-item-stock text-end hide-xl-down">';
					if($eProduct->acceptStock()) {
						$h .= \product\StockUi::link($eProduct, 'color-text', withExpired: TRUE);
					} else if($hasOwnStock) {
						// La croix des prix, pour le même fait : cette ligne pourrait tenir une
						// quantité et n'en tient aucune. Une cellule vide se lit comme une
						// donnée manquante.
						$h .= \Asset::icon('x');
					}
				$h .= '</td>';
			}

			$h .= '<td class="product-item-unit hide-sm-down" data-label="'.s("Unité").'">';
				$h .= $isFamily ? '' : \product\UnitUi::getSingular($eProduct['unit']);
			$h .= '</td>';

			$h .= '<td class="product-item-price t-highlight text-end" data-label="'.s("Particulier").'">';

				if($hasOwnPrice === FALSE) {
					$h .= $isFamily ? '' : VariantUi::getSameAsFamilyValue();
				} else if($eProduct['private'] === FALSE) {
					$h .= \Asset::icon('x');
				} else {

					$taxes = $eStructure->conf()['hasVat'] ? ' <span class="util-annotation">'.self::getTaxes('private').'</span>' : '';

					if($eProduct['privatePrice'] !== NULL) {
						$value = \util\TextUi::money($eProduct['privatePrice']).$taxes;
						if($eProduct['privatePriceInitial'] !== NULL) {
							$h .= new PriceUi()->priceWithoutDiscount($eProduct['privatePriceInitial'], unit: $taxes);
						}
					} else if($eProduct['proPrice'] !== NULL) {
						$value = '<span class="color-muted">'.\Asset::icon('magic').' ';
							$value .= \util\TextUi::money($eProduct->calcPrivateMagicPrice($eStructure->hasVat())).$taxes;
						$value .= '</span>';
					} else {
						$value = \Asset::icon('question');
					}

					$h .= $quickPrice('privatePrice', $value);
					$h .= self::getVolumes($eProduct->getEffectivePriceSteps('private'), $eProduct['unit'], stacked: TRUE);

				}

			$h .= '</td>';

			$h .= '<td class="product-item-price t-highlight text-end" data-label="'.s("Pro").'">';

				if($hasOwnPrice === FALSE) {
					$h .= $isFamily ? '' : VariantUi::getSameAsFamilyValue();
				} else if($eProduct['pro'] === FALSE) {
					$h .= \Asset::icon('x');
				} else {

					$taxes = $eStructure->conf()['hasVat'] ? ' <span class="util-annotation">'.self::getProTaxes($eProduct).'</span>' : '';

					$proMagicPrice = $eProduct->calcProMagicPrice($eStructure->hasVat());

					if($eProduct['proPrice']) {
						$value = self::getProPriceValue($eProduct, $eProduct['proPrice'], $taxes);
						if($eProduct['proPriceInitial'] !== NULL) {
							$h .= new PriceUi()->priceWithoutDiscount($eProduct->isProPriceIncluding() ? $eProduct->calcPriceIncludingVat($eProduct['proPriceInitial']) : $eProduct['proPriceInitial'], unit: $taxes);
						}
					} else if($eProduct['privatePrice'] and $proMagicPrice !== NULL) {
						$value = '<span class="color-muted">'.\Asset::icon('magic').' ';
							$value .= self::getProPriceValue($eProduct, $proMagicPrice, $taxes);
						$value .= '</span>';
					} else {
						$value = \Asset::icon('question');
					}

					$h .= $quickPrice('proPrice', $value);
					$h .= self::getVolumes(self::getEffectivePriceStepsDisplayed($eProduct, 'pro'), $eProduct['unit'], $eProduct['proPackaging'], stacked: TRUE);

				}

			$h .= '</td>';

			if($eStructure->conf()['hasVat']) {

				$h .= '<td class="text-center product-item-vat" data-label="'.s("TVA").'">';
					$h .= self::getVatRate($eStructure, $eProduct['vat']);
				$h .= '</td>';

			}

			switch($displayColumn) {

				case \structure\Member::TURNOVER :
					if(\structure\StructureSetting::hasCommercialisationApp()) {
						$h .= \selling\ProductUi::getListTurnover($eStructure, $eProduct);
					}
					break;

				case \structure\Member::ACCOUNT :
					$h .= '<td class="text-end t-highlight hide-lg-down">';

						if($isVariant === FALSE) {

							if($eProduct['privateAccountNumber'] !== NULL) {
								$h .= $eProduct->quick('privateAccountNumber', encode($eProduct['privateAccountNumber']), validate: ['canUpdateAccounting']);
							} else if($eProduct['profileAccountNumber']['privateAccountNumber'] !== NULL) {
								$h .= $eProduct->quick('privateAccountNumber', $this->getAccountNumberInherited($eProduct['profileAccountNumber']['privateAccountNumber']), validate: ['canUpdateAccounting']);
							} else {
								$h .= \Asset::icon('x');
							}

						}

					$h .= '</td>';
					$h .= '<td class="text-end t-highlight hide-lg-down td-min-content">';

						if($isVariant === FALSE) {

							// Dans l'ordre où l'export cherche le compte d'une vente pro (selling\Item::getAccountNumber())
							if($eProduct['proAccountNumber'] !== NULL) {
								$value = encode($eProduct['proAccountNumber']);
							} else if($eProduct['profileAccountNumber']['proAccountNumber'] !== NULL) {
								$value = $this->getAccountNumberInherited($eProduct['profileAccountNumber']['proAccountNumber']);
							} else if($eProduct['privateAccountNumber'] !== NULL) {
								$value = $this->getAccountNumberPrivateForPro($eProduct['privateAccountNumber']);
							} else if($eProduct['profileAccountNumber']['privateAccountNumber'] !== NULL) {
								$value = $this->getAccountNumberPrivateForPro($eProduct['profileAccountNumber']['privateAccountNumber']);
							} else {
								$value = NULL;
							}

							if($value !== NULL) {
								$h .= $eProduct->quick('proAccountNumber', $value, validate: ['canUpdateAccounting']);
							} else {
								$h .= \Asset::icon('x');
							}

						}

					$h .= '</td>';
					break;

			}

			// Au téléphone, l'interrupteur cède la place au geste d'état du plateau, et l'état d'un produit désactivé se
			// lit par son badge.
			$h .= '<td class="product-item-status td-min-content hide-sm-down">';
				$h .= $this->toggle($eProduct);
			$h .= '</td>';

			$h .= \main\DesignUi::getListSwipe($this->getSwipe($eProduct));

			$h .= '<td class="product-item-actions">';
				if($eProduct->canWrite()) {
					// Le chevron du téléphone, sans jumeau : au bureau, la roue porte les gestes dans un menu, dont aucun lien
					// n'ouvre le rang entier, et le CSS ne tire pas de la roue le lien qui couvre le rang.
					$h .= '<a href="'.self::url($eProduct).'" class="util-link-cover hide-md-up">'.\Asset::icon('chevron-right').'</a>';
				}
				$h .= $this->getUpdate($eProduct, 'hide-sm-down');
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	public function getCategories(\Collection $cCategory, array $products, \Search $search): string {

		if($cCategory->empty()) {
			return '';
		}

		$eCategorySelected = $search->get('category');

		// Chaque catégorie a sa propre pagination, et la page en cours peut ne pas exister dans une autre
		$request = \util\HttpUi::removeArgument(LIME_REQUEST, 'page');

		$tabs = '';

		foreach($cCategory as $eCategory) {

			$url = \util\HttpUi::setArgument($request, 'category', $eCategory['id'], FALSE);

			$tabs .= '<a href="'.$url.'" class="tab-item '.(($eCategorySelected->notEmpty() and $eCategorySelected['id'] === $eCategory['id']) ? 'selected' : '').'"><span class="tab-item-vignette">'.CategoryUi::getVignette($eCategory, '2rem').'</span><span class="tab-item-name">'.encode($eCategory['name']).'</span> '.\main\DesignUi::getCounter($products[$eCategory['id']] ?? 0, 'solid').'</a>';

		}

		$uncategorized = ($products[''] ?? 0);

		if($uncategorized > 0) {

			$url = \util\HttpUi::setArgument($request, 'category', '', FALSE);

			$tabs .= '<a href="'.$url.'" class="tab-item '.($eCategorySelected->empty() ? 'selected' : '').'"><span class="tab-item-vignette"></span><span class="tab-item-name">'.s("Non catégorisé").'</span> '.\main\DesignUi::getCounter($uncategorized, 'solid').'</a>';

		}

		return \main\DesignUi::getPageTabs($tabs, fold: TRUE);

	}

	public function getBatch(\structure\Structure $eStructure, \Collection $cCategory): string {

		$menu = '';

		if($cCategory->count() > 0) {

			$menu .= '<a data-dropdown="top-start" class="batch-category batch-item">';
				$menu .= \Asset::icon('tag');
				$menu .= '<span>'.s("Catégorie").'</span>';
			$menu .= '</a>';

			$menu .= '<div class="dropdown-list">';
				$menu .= '<div class="dropdown-title">'.s("Changer de catégorie").'</div>';
				foreach($cCategory as $eCategory) {
					$menu .= '<a data-ajax-submit="/product/product:doUpdateCategoryCollection" data-ajax-target="#batch-product-form" post-category="'.$eCategory['id'].'" class="dropdown-item">'.encode($eCategory['name']).'</a>';
				}
				$menu .= '<a data-ajax-submit="/product/product:doUpdateCategoryCollection" data-ajax-target="#batch-product-form" post-category="" class="dropdown-item"><i>'.s("Non catégorisé").'</i></a>';
			$menu .= '</div>';

		}

		if(
			$eStructure->hasAccounting() and
			$eStructure->canManageAccounting() and
			$eStructure->isCashReceipts(\Clock::date()) === FALSE
		) {
			$menu .= '<a data-ajax-submit="/product/product:updateAccountNumber" data-ajax-method="get" class="batch-item">'.\Asset::icon('journal-text').'<span>'.s("Numéro de compte").'</span></a>';
		}

		$menu .= '<a data-ajax-submit="/product/product:doUpdateStatusCollection" post-status="'.Product::ACTIVE.'" data-confirm="'.s("Activer ces produits ?").'" class="batch-item">';
			$menu .= \Asset::icon('toggle-on');
			$menu .= '<span>'.s("Activer").'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax-submit="/product/product:doUpdateStatusCollection" post-status="'.Product::INACTIVE.'" data-confirm="'.s("Désactiver ces produits ?").'" class="batch-item">';
			$menu .= \Asset::icon('toggle-off');
			$menu .= '<span>'.s("Désactiver").'</span>';
		$menu .= '</a>';

		// Caché dès qu'un produit sélectionné ne se supprime pas, une famille qui a des variantes par exemple
		$danger = '<a data-ajax-submit="/product/product:deleteCollection" data-ajax-method="get" data-batch-test="accept-delete" data-batch-not-only="hide" class="batch-item">';
			$danger .= \Asset::icon('trash');
			$danger .= '<span>'.s("Supprimer").'</span>';
		$danger .= '</a>';

		return \util\BatchUi::group('batch-product', $menu, $danger, title: s("Pour les produits sélectionnés"));

	}

	/**
	 * La confirmation de la suppression groupée. Un produit déjà vendu reste lisible sur ses ventes, et celui qui sert à
	 * une boutique quitte ses catalogues : ses clients ne le commandent plus.
	 */
	public function deleteCollection(\Collection $cProduct): \Panel {

		$form = new \util\FormUi();

		$action = $form->open('product-delete-collection');
			foreach($cProduct as $eProduct) {
				$action .= $form->hidden('ids[]', $eProduct);
			}
			$action .= '<a data-ajax-submit="/product/product:doDeleteCollection" class="btn btn-danger">'.p("Supprimer le produit", "Supprimer les {value} produits", $cProduct->count()).'</a>';
		$action .= $form->close();

		return \main\DesignUi::getDeletePanel(
			'panel-product-delete-collection',
			p("Supprimer un produit", "Supprimer {value} produits", $cProduct->count()),
			'',
			[
				p("Il disparait de votre liste de produits.", "Ils disparaissent de votre liste de produits.", $cProduct->count()),
				p("Il sort des catalogues de vos boutiques, et vos clients ne peuvent plus le commander.", "Ils sortent des catalogues de vos boutiques, et vos clients ne peuvent plus les commander.", $cProduct->count()),
			],
			[
				p("Vos ventes et vos factures passées le gardent.", "Vos ventes et vos factures passées les gardent.", $cProduct->count()),
			],
			p("Vous allez supprimer {value} produit.", "Vous allez supprimer {value} produits.", $cProduct->count()),
			$action
		);

	}

	public static function getInfos(Product $eProduct, bool $includeQuality = TRUE, bool $includeUnit = FALSE, bool $includeDistribution = TRUE, bool $link = TRUE, bool $withPrincipal = FALSE, string $unitClass = ''): string {

		\Asset::css('product', 'product.css');

		$h = '<div class="product-item-label">';

			$h .= '<div>';

				if($link and $eProduct->canWrite()) {
					$h .= '<a href="'.self::url($eProduct).'" class="product-item-label-name util-list-subject">'.$eProduct->getName('html', $withPrincipal).'</a>';
				} else {
					$h .= '<span class="product-item-label-name util-list-subject">'.$eProduct->getName('html', $withPrincipal).'</span>';
				}

				if(
					$includeDistribution and
					$eProduct['distribution'] === Product::RESALE
				) {

					$h .= '<span class="product-item-label-distribution badge badge-outline">';
						$h .= self::p('distribution')->shortValues[$eProduct['distribution']];
					$h .= '</span>';

				}

				if($includeUnit) {

					if($eProduct['unit']->notEmpty()) {
						$h .= '<span class="product-item-label-unit '.$unitClass.'">'.UnitUi::getSingular($eProduct['unit']).'</span>';
					}

				}

			$h .= '</div>';

			if($includeQuality) {
				$h .= ProductUi::getMarksLogos($eProduct, '1.5rem');
			}

		$h .= '</div>';

		$more = self::getDetails($eProduct);

		if($eProduct['discountable'] === FALSE) {
			$more[] = '<span>'.s("Pas de remise").'</span>';
		}

		if($more) {
			$h .= '<div class="product-item-infos">'.implode(' | ', $more).'</div>';
		}

		return $h;


	}

	public static function getDetails(Product $eProduct, array $properties = ['reference', 'additional', 'origin']): array {

		$more = [];

		if(in_array('reference', $properties) and $eProduct['reference']) {
			$more[] = '<span>'.$eProduct['reference'].'</span>';
		}

		if(in_array('additional', $properties) and $eProduct['additional']) {
			$more[] = '<span>'.encode($eProduct['additional']).'</span>';
		}

		if(in_array('origin', $properties) and $eProduct['origin']) {
			$more[] = '<span>'.s("Origine {value}", '<u>'.encode($eProduct['origin']).'</u>').'</span>';
		}

		return $more;

	}

	public static function getVignette(Product $eProduct, string $size, bool $public = FALSE, bool $withComplement = FALSE): string {

		$eProduct->expects(['id', 'vignette', 'profile']);

		$ui = new \media\ProductVignetteUi();

		$class = 'media-circle-view ';
		$style = '';

		if($eProduct['vignette'] === NULL) {

			$class .= ' media-vignette-default';
			$content = match($eProduct['profile']) {
				Product::SHIPPING => \Asset::icon('truck'),
				Product::PASS => \Asset::icon('basket'),
				Product::BASKET => \Asset::icon('basket2'),
				default => \Asset::icon('box')
			};

		} else {

			$format = $ui->convertToFormat($size);

			$style .= 'background-image: url('.$ui->getUrlByElement($eProduct, $format).');';
			$content = '';

		}

		if($public === FALSE and $withComplement) {
			$content .= self::getVignetteComplement($eProduct);
		}

		return '<div class="'.$class.'" style="'.$ui->getSquareCss($size).'; '.$style.'">'.$content.'</div>';

	}

	public static function getVignetteComplement(Product $eProduct): string {

		if(
			$eProduct['plant']->notEmpty() and
			($eProduct['plant']['fqn'] !== NULL or $eProduct['plant']['vignette'] !== NULL)
		) {
			return self::getVignettePlant($eProduct);
		} else {
			return self::getVignetteProfile($eProduct);
		}

	}

	public static function getVignettePlant(Product $eProduct): string {

		return '<div class="product-vignette-plant" style="border-color: var(--plant);">'.\plant\PlantUi::getVignette($eProduct['plant'], '1.25rem').'</div>';

	}

	public static function getVignetteProfile(Product $eProduct): string {

		\Asset::css('product', 'product.css');

		$color = self::getProfileColor($eProduct['profile']);

		return '<div class="product-vignette-profile" style="border-color: '.$color.'; color: '.$color.';">'.self::p('profile')->icons[$eProduct['profile']].'</div>';

	}

	/**
	 * `$words` : seul à dire l'état sur la fiche, l'interrupteur de son titre le dit en mots, comme celui d'un
	 * client (`\selling\CustomerUi::toggle()`).
	 */
	public function toggle(Product $eProduct, ?string $place = NULL, bool $words = FALSE) {

		$active = ($eProduct['status'] === Product::ACTIVE);

		// Sans le droit d'écrire, l'interrupteur est inerte et le dit, comme celui d'un client : un bouton sans destination
		// aurait l'air de répondre.
		$attributes = ['id' => 'product-switch-'.($place !== NULL ? $place.'-' : '').$eProduct['id']];

		if($eProduct->canWrite()) {
			$attributes += [
				'data-ajax' => '/product/product:doUpdateStatus',
				'post-id' => $eProduct['id'],
				'post-status' => $active ? Product::INACTIVE : Product::ACTIVE
			];
		} else {
			$attributes['disabled'] = TRUE;
		}

		return \util\TextUi::switch($attributes, $active, $words ? s("Activé") : NULL, $words ? s("Désactivé") : NULL);

	}

	public function displayTitle(Product $eProduct): string {

		$title = $eProduct->getName('html');

		// L'unité est celle d'une ligne vendue : un contenant n'en a pas une qui
		// vaudrait pour sa famille, où le kilo et la pièce cohabitent. Même critère que la variété, portée par getName().
		if($eProduct['unit']->notEmpty() and $eProduct['variants'] === 0) {
			$title .= '<span class="product-display-unit">'.\product\UnitUi::getBy($eProduct['unit']).'</span>';
		}

		// L'interrupteur se pose avec les gestes, à droite du titre, comme celui de la fiche d'un client (`CustomerUi::displayTitle()`).
		return \main\DesignUi::getPageHeader(
			$title,
			logo: new \media\ProductVignetteUi()->getCamera($eProduct, size: '3rem'),
			tools: ($eProduct->isManipulable() ? $this->toggle($eProduct, words: TRUE) : '').(\structure\StructureSetting::hasCommercialisationApp() ? \selling\ProductUi::getTitleTools($eProduct) : '')
		);

	}

	/**
	 * La fiche d'un produit : ses prix en tête, puis ce qui le décrit, en rangées util-record, et au pied ce que la
	 * commercialisation en a vendu. Ses gestes se posent à côté en disques, comme ceux de la fiche d'une personne
	 * (`structure\MemberUi::getUserRecord()`) : en colonne à droite à partir de 992 px, dessous sinon.
	 */
	public function display(Product $eProduct): string {

		if($eProduct->isManipulable() === FALSE) {
			return '';
		}

		$items = ($eProduct['variants'] > 0) ? $this->getRecordPrincipalItems($eProduct) : $this->getRecordItems($eProduct);

		if($eProduct['discountable'] === FALSE) {
			$items .= \main\DesignUi::getRecordItem(s("Remises"), s("Non appliquées"));
		}

		$actions = $this->getActions($eProduct);

		$content = '<ul class="util-record-list">'.$items.'</ul>';

		if(\structure\StructureSetting::hasCommercialisationApp()) {
			$content .= \selling\ProductUi::getAnalyze($eProduct);
		}

		// Le pied ne porte que les ventes d'une année et cinq barres : étroit, il laisse la place aux rangées.
		$record = \main\DesignUi::getRecord($content, fit: 'wide-narrow');

		// Sans geste, la fiche prend toute la largeur : util-record-side réserve sinon la colonne des gestes, qui
		// resterait vide.
		if($actions === '') {
			return '<div class="mb-2">'.$record.'</div>';
		}

		$h = '<div class="util-record-side mb-2">';
			$h .= $record;
			$h .= $actions;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les rangées d'un produit sans variante : ses prix, puis ses propriétés dans l'ordre de son formulaire.
	 */
	protected function getRecordItems(Product $eProduct): string {

		// Le type ne se dit que là où le nom du produit ne suffit pas à le lire : un panier et un produit composé à contenu fixe.
		$h = $eProduct->isComposed() ? \main\DesignUi::getRecordItem(s("Type"), self::p('profile')->values[$eProduct['profile']]) : '';

		$h .= $this->getRecordPrices($eProduct);

		if($eProduct['reference'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(self::getPropertyLabel('reference', $eProduct), encode($eProduct['reference']));
		}

		if($eProduct['distribution'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(self::p('distribution')->label, self::p('distribution')->shortValues[$eProduct['distribution']]);
		}

		if($eProduct['origin'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(self::p('origin')->label, encode($eProduct['origin']));
		}

		$h .= $this->getRecordQuality($eProduct);

		if($eProduct['category']->notEmpty()) {
			$h .= \main\DesignUi::getRecordItem(self::p('category')->label, encode($eProduct['category']['name']));
		}

		if($eProduct['structure']->conf()['hasVat']) {
			$h .= \main\DesignUi::getRecordItem(self::p('vat')->label, self::getVatRate($eProduct['structure'], $eProduct['vat']));
		}

		if($eProduct->isComposed()) {
			$h .= \main\DesignUi::getRecordItem(s("Composition"), ($eProduct['compositionVisibility'] === Product::PRIVATE) ? s("surprise") : s("visible"));
		}

		if($eProduct['additional'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Complément"), encode($eProduct['additional']), class: 'util-record-item-wide');
		}

		if($eProduct['plant']->notEmpty()) {
			$h .= \main\DesignUi::getRecordItem(self::p('plant')->label, \plant\PlantUi::link($eProduct['plant']));
		}

		if($eProduct['ingredients'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(self::p('ingredients')->label, \util\TextUi::multiline($eProduct['ingredients']), class: 'util-record-item-wide');
		}

		if($eProduct['packaging'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(self::p('packaging')->label, encode($eProduct['packaging']));
		}

		if($eProduct['allergens'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(self::p('allergens')->label, \util\TextUi::multiline($eProduct['allergens']), class: 'util-record-item-wide');
		}

		return $h;

	}

	/**
	 * Les rangées d'un principal, réduites à ce que la grille des variantes ne montre pas ; le reste vit sur les
	 * lignes de la grille. En prix commun, les prix de la famille viennent en tête, comme ceux d'un produit seul.
	 */
	protected function getRecordPrincipalItems(Product $eProduct): string {

		$h = ($eProduct['priceMode'] === Product::SHARED) ? $this->getRecordPrices($eProduct) : '';

		if($eProduct['plant']->notEmpty()) {
			$h .= \main\DesignUi::getRecordItem(self::p('plant')->label, \plant\PlantUi::link($eProduct['plant']));
		}

		$h .= $this->getRecordQuality($eProduct);

		if($eProduct['distribution'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(self::p('distribution')->label, self::p('distribution')->shortValues[$eProduct['distribution']]);
		}

		if($eProduct['structure']->conf()['hasVat']) {
			$h .= \main\DesignUi::getRecordItem(self::p('vat')->label, self::getVatRate($eProduct['structure'], $eProduct['vat']));
		}

		$h .= new VariantUi()->getPriceModeItem($eProduct);

		return $h;

	}

	protected function getRecordQuality(Product $eProduct): string {

		$logos = self::getMarksLogos($eProduct, '1.5rem');

		return \main\DesignUi::getRecordItem(s("Signe de qualité"), ($logos === '') ? '<span class="util-empty">'.s("Aucun").'</span>' : $logos);

	}

	public function getTabs(Product $eProduct): string {

		$isPrincipal = ($eProduct['variants'] > 0);

		// En prix par variante, le prix vit sur les lignes : l'onglet Variantes porte aussi les prix
		// personnalisés. En prix commun, ils reviennent dans leur onglet, à côté de Variantes.
		$isPriceShared = ($isPrincipal and $eProduct['priceMode'] === Product::SHARED);

		// La composition d'un produit composé vient en tête et s'ouvre la première. Les prix de base sont
		// dans la fiche : les ventes et les achats passent devant les prix par client.
		// La version publique n'a ni ventes, ni prix personnalisés, ni compositions vendues : la fiche s'y réduit
		// au produit.
		if(\structure\StructureSetting::hasCommercialisationApp()) {
			$tabsBefore = \selling\ProductUi::getTabsBefore($eProduct);
			$tabsAfter = \selling\ProductUi::getTabsAfter($eProduct);
			$grid = \selling\ProductUi::getGrid($eProduct);
		} else {
			$tabsBefore = [];
			$tabsAfter = [];
			$grid = '';
		}

		$hasGridTab = ($eProduct->isManipulable() and ($isPrincipal === FALSE or $isPriceShared) and $grid !== '');

		// restore() rouvre l'onglet que le navigateur a gardé pour cet identifiant : la fiche composée, celle d'un
		// principal et celle d'un produit seul ont chacune le leur, pour que l'onglet ouvert sur l'une ne remplace
		// pas sur l'autre celui qu'elle ouvre d'office.
		if($tabsBefore !== []) {
			$defaultTab = $tabsBefore[0]['id'];
			$tabsId = 'product-tabs-composed';
		} else if($isPrincipal and $eProduct->isManipulable()) {
			$defaultTab = self::TAB_VARIANTS;
			$tabsId = 'product-tabs-family';
		} else {
			$defaultTab = ($tabsAfter !== []) ? $tabsAfter[0]['id'] : self::TAB_GRID;
			$tabsId = 'product-tabs-record';
		}

		$items = '';
		$panels = '';

		foreach($tabsBefore as $tab) {
			$items .= \main\DesignUi::getTabItem($tab['id'], $tab['label'], $tab['id'] === $defaultTab);
			$panels .= '<div class="tab-panel '.($tab['id'] === $defaultTab ? 'selected' : '').'" data-tab="'.$tab['id'].'">'.$tab['panel'].'</div>';
		}

		if($isPrincipal and $eProduct->isManipulable()) {

			$items .= \main\DesignUi::getTabItem(self::TAB_VARIANTS, s("Variantes").\main\DesignUi::getCounter($eProduct['cProductVariant']->count(), 'solid'), $defaultTab === self::TAB_VARIANTS);

			$panels .= '<div class="tab-panel '.($defaultTab === self::TAB_VARIANTS ? 'selected' : '').'" data-tab="'.self::TAB_VARIANTS.'">';
				$panels .= new VariantUi()->getSection($eProduct, $eProduct['cProductVariant']);
				if($isPriceShared === FALSE and $grid !== '') {
					$panels .= '<br/>';
					$panels .= $grid;
				}
			$panels .= '</div>';

		}

		foreach($tabsAfter as $tab) {
			$items .= \main\DesignUi::getTabItem($tab['id'], $tab['label'], $tab['id'] === $defaultTab);
			$panels .= '<div class="tab-panel '.($tab['id'] === $defaultTab ? 'selected' : '').'" data-tab="'.$tab['id'].'">'.$tab['panel'].'</div>';
		}

		if($hasGridTab) {

			// Le nombre de prix vient de la commercialisation, qui pose cGrid quand elle pose la grille
			// (selling\ProductLib::loadDisplay()).
			$items .= \main\DesignUi::getTabItem(self::TAB_GRID, s("Prix par client").($eProduct['cGrid']->notEmpty() ? \main\DesignUi::getCounter($eProduct['cGrid']->count(), 'solid') : ''), $defaultTab === self::TAB_GRID);
			$panels .= '<div class="tab-panel '.($defaultTab === self::TAB_GRID ? 'selected' : '').'" data-tab="'.self::TAB_GRID.'">'.$grid.'</div>';

		}

		if($items === '') {
			return '';
		}

		$h = '<div class="tabs tabs-h" id="'.$tabsId.'" onrender="'.encode('Lime.Tab.restore(this, "'.$defaultTab.'", "'.GET('tab', [self::TAB_VARIANTS, self::TAB_GRID], '').'")').'">';
			$h .= '<div class="tabs-item">'.$items.'</div>';
			$h .= $panels;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les prix de base du produit, en tête de sa fiche : une rangée par public, et sous chacune sa remise sur volume.
	 */
	protected function getRecordPrices(Product $eProduct): string {

		$h = $this->getRecordPrice($eProduct, 'private');
		$h .= self::getPriceStepsPresentation($eProduct, 'private', $eProduct['structure']->conf()['hasVat'] ? self::getTaxes('private') : '');
		$h .= $this->getRecordPrice($eProduct, 'pro');
		$h .= self::getPriceStepsPresentation($eProduct, 'pro', self::getProTaxes($eProduct));

		return $h;

	}

	/**
	 * La rangée du prix d'un public : le prix appliqué, suivi du colis en gris pour les pros et du multiple de
	 * vente en badge s'il diffère de celui que le produit pose de lui-même, puis dessous le prix de base barré
	 * quand une remise s'applique. Sous 768 px, le socle pose le colis sous le prix, comme toute précision d'une
	 * fiche à branches (component.css, `.util-record-branches .util-record-value .util-annotation`), et
	 * util-annotation-inline-sm-down n'y change rien. Chaque morceau s'ouvre sur sa saisie rapide, sauf le barré, que la
	 * saisie du prix porte aussi.
	 */
	protected function getRecordPrice(Product $eProduct, string $for): string {

		$label = ($for === 'private') ? s("Particulier") : s("Pro");

		if($eProduct[$for] === FALSE) {
			return \main\DesignUi::getRecordItem($label, '<span class="util-empty">'.s("Pas de vente").'</span>');
		}

		// Prix de famille : sur une variante en prix commun, le prix vit sur le principal.
		// La valeur reste lue ici, mais sans le geste qui l'éditerait : ProductLib::update()
		// écarte ces colonnes, le quick s'y refermerait sans rien dire.
		$isPriceShared = (
			$eProduct['variantOf']->notEmpty() and
			$eProduct['variantOf']['priceMode'] === Product::SHARED
		);

		$quick = fn(string $property, string $value) => $isPriceShared ? $value : $eProduct->quick($property, $value);

		$unit = \product\UnitUi::getBy($eProduct['unit']);
		$calculated = NULL;
		$initial = NULL;

		if($for === 'private') {

			$taxes = $eProduct['structure']->conf()['hasVat'] ? self::getTaxes('private') : '';

			if($eProduct['privatePrice']) {
				$value = \util\TextUi::money($eProduct['privatePrice']).' '.$taxes.$unit;
				if($eProduct['privatePriceInitial']) {
					$initial = '<span class="util-strikethrough">'.\util\TextUi::money($eProduct['privatePriceInitial']).' '.$taxes.$unit.'</span>';
				}
			} else if($eProduct['proPrice']) {
				$value = \Asset::icon('magic').' '.\util\TextUi::money($eProduct->calcPrivateMagicPrice($eProduct['structure']->hasVat())).' '.$taxes.$unit;
				$calculated = s("calculé depuis le prix pro");
			} else {
				$value = NULL;
			}

		} else {

			$taxes = self::getProTaxes($eProduct);
			$proMagicPrice = $eProduct->calcProMagicPrice($eProduct['structure']->hasVat());

			if($eProduct['proPrice']) {
				$value = self::getProPriceValue($eProduct, $eProduct['proPrice'], ' '.$taxes, $unit);
				if($eProduct['proPriceInitial']) {
					$initial = self::getProPriceValue($eProduct, $eProduct['proPriceInitial'], ' '.$taxes, $unit, withoutDiscount: TRUE);
				}
			} else if($eProduct['privatePrice'] and $proMagicPrice !== NULL) {
				$value = \Asset::icon('magic').' '.self::getProPriceValue($eProduct, $proMagicPrice, ' '.$taxes, $unit);
				$calculated = s("calculé depuis le prix particulier");
			} else {
				$value = NULL;
			}

		}

		$h = $quick($for.'Price', $value ?? '<span class="util-empty">'.s("Aucun prix").'</span>');

		if($calculated !== NULL) {
			$h .= ' <span class="util-annotation">'.$calculated.'</span>';
		}

		if($for === 'pro' and $eProduct['proPackaging'] !== NULL) {
			$h .= ' <div class="util-annotation">'.$quick('proPackaging', s("colis de {value}", \product\UnitUi::getValue($eProduct['proPackaging'], $eProduct['unit']))).'</div>';
		}

		$stepDisplayed = self::getStepDisplayed($eProduct, $for);

		if($stepDisplayed !== NULL) {
			$h .= ' '.$quick($for.'Step', '<span class="badge badge-neutral">'.s("× {value}", \product\UnitUi::getValue($stepDisplayed, $eProduct['unit'])).'</span>');
		}

		// En précision, le prix de base tient sur sa ligne : le trait de util-strikethrough est posé sur la boite
		// du texte, il ne suivrait pas un prix coupé en deux.
		if($initial !== NULL) {
			$h .= ' <div class="util-annotation util-annotation-below">'.$initial.'</div>';
		}

		return \main\DesignUi::getRecordItem($label, $h);

	}

	/**
	 * L'état d'un produit désactivé sur sa carte au téléphone, où l'interrupteur part ; au bureau, l'interrupteur le dit.
	 */
	public static function getDisabledBadge(): string {
		// Le second rendu de l'état que dit l'interrupteur : le CSS ne tire pas un mot d'un interrupteur.
		return '<span class="badge badge-neutral hide-md-up">'.self::p('status')->values[Product::INACTIVE].'</span>';
	}

	/**
	 * Les gestes que le glissé découvre sous la carte d'un rang, au téléphone, à la place de la roue et de
	 * l'interrupteur : l'état et la modification. Les autres gestes de la roue restent dans la tête de la fiche.
	 */
	protected function getSwipe(Product $eProduct): string {

		if($eProduct->canWrite() === FALSE) {
			return '';
		}

		$h = $this->getSwipeStatus($eProduct);
		$h .= \main\DesignUi::getListSwipeAction('pencil-fill', s("Modifier"), 'secondary', 'href="/product/product:update?id='.$eProduct['id'].'"');

		return $h;

	}

	/**
	 * Le geste d'état du plateau, que la réponse de `doUpdateStatus` remplace : il ne lit que `id` et `status`.
	 */
	public function getSwipeStatus(Product $eProduct): string {

		$isActive = ($eProduct['status'] === Product::ACTIVE);

		$attributes = 'id="product-swipe-status-'.$eProduct['id'].'" data-ajax="/product/product:doUpdateStatus" post-id="'.$eProduct['id'].'" post-status="'.($isActive ? Product::INACTIVE : Product::ACTIVE).'"';

		return $isActive ?
			\main\DesignUi::getListSwipeAction('toggle-off', s("Désactiver"), 'primary', $attributes) :
			\main\DesignUi::getListSwipeAction('toggle-on', s("Activer"), 'success', $attributes);

	}

	/**
	 * Les gestes d'un produit, dans l'ordre de sa roue : chacun a son libellé, son icône, ses attributs (le lien ou
	 * l'action, et la confirmation de ce qui ne se défait pas) et son groupe, que la roue sépare d'un filet. La roue d'un
	 * rang de la liste (getUpdate()) et les disques de la fiche (getActions()) les lisent ici.
	 */
	protected function getGestures(Product $eProduct): array {

		if($eProduct->canWrite() === FALSE) {
			return [];
		}

		$isVariant = $eProduct['variantOf']->notEmpty();

		$gestures = [];

		$gestures[] = ['label' => $isVariant ? s("Modifier la variante") : s("Modifier le produit"), 'icon' => 'pencil', 'attributes' => ['href' => '/product/product:update?id='.$eProduct['id']], 'group' => 0];

		// Sans l'offre des variantes, le geste reste à sa place et ouvre l'affiche de l'offre : rien ne bouge dans ce menu
		// le jour de la souscription (planche validée le 2026-11-20).
		if(
			$isVariant === FALSE and
			$eProduct['variants'] === 0 and
			$eProduct->acceptEnableVariants()
		) {
			$url = $eProduct['structure']->acceptFeature(\structure\Structure::FEATURE_VARIANTS) ? VariantUi::urlCreate($eProduct) : VariantUi::urlOffer($eProduct);
			$gestures[] = ['label' => s("Ajouter une variante"), 'icon' => 'diagram-3', 'attributes' => ['href' => $url], 'group' => 1];
		}
		if($eProduct->acceptDisableVariants()) {
			$gestures[] = ['label' => s("Désactiver les variantes"), 'icon' => 'diagram-3', 'attributes' => ['data-ajax' => '/product/product:doDisableVariants', 'post-id' => $eProduct['id'], 'data-confirm' => s("La variante restante redeviendra un produit sans variante. Continuer ?")], 'group' => 1];
		}
		if(
			$eProduct->acceptDuplicate() and
			($isVariant === FALSE or $eProduct['structure']->acceptFeature(\structure\Structure::FEATURE_VARIANTS))
		) {
			$gestures[] = ['label' => $isVariant ? s("Dupliquer la variante") : s("Dupliquer le produit"), 'icon' => 'copy', 'attributes' => ['href' => '/product/product:create?structure='.$eProduct['structure']['id'].'&from='.$eProduct['id']], 'group' => 1];
		}
		if($eProduct->assertDelete()) {
			$gestures[] = ['label' => $isVariant ? s("Supprimer la variante") : s("Supprimer le produit"), 'icon' => 'trash', 'attributes' => ['data-ajax' => '/product/product:doDelete', 'post-id' => $eProduct['id'], 'data-confirm' => $isVariant ? s("Confirmer la suppression de la variante ?") : s("Confirmer la suppression du produit ?")], 'group' => 1];
		}
		if($eProduct->acceptEnableStock()) {
			$gestures[] = ['label' => s("Activer le suivi du stock"), 'icon' => 'box', 'attributes' => ['data-ajax' => '/product/stock:doEnableStock', 'post-id' => $eProduct['id']], 'group' => 2];
		}
		if($eProduct->acceptDisableStock()) {
			$gestures[] = ['label' => s("Désactiver le suivi du stock"), 'icon' => 'box', 'attributes' => ['data-ajax' => '/product/stock:doDisableStock', 'post-id' => $eProduct['id'], 'data-confirm' => s("Confirmer la désactivation du suivi de stock pour ce produit ?")], 'group' => 2];
		}

		return $gestures;

	}

	protected function getUpdate(Product $eProduct, string $class = ''): string {

		$gestures = $this->getGestures($eProduct);

		if($gestures === []) {
			return '';
		}

		$items = '';
		$group = 0;

		foreach($gestures as $gesture) {

			if($gesture['group'] !== $group) {
				$items .= '<div class="dropdown-divider"></div>';
				$group = $gesture['group'];
			}

			// Dans la roue, seul le suivi du stock porte son icône : elle le distingue des gestes sur le produit lui-même.
			$icon = ($gesture['icon'] === 'box') ? \Asset::icon('box').'  ' : '';

			$items .= '<a '.attrs($gesture['attributes'] + ['class' => 'dropdown-item']).'>'.$icon.$gesture['label'].'</a>';

		}

		return \main\DesignUi::getGear($items, encode($eProduct->getName()), $class);

	}

	/**
	 * Les gestes de la fiche en disques, à côté d'elle, comme ceux de la fiche d'une personne
	 * (`structure\MemberUi::getUserRecord()`) : ce qui détruit vient en dernier.
	 */
	protected function getActions(Product $eProduct): string {

		$gestures = $this->getGestures($eProduct);

		if($gestures === []) {
			return '';
		}

		// La roue garde la suppression dans son groupe, avant le stock ; en disques, elle passe après tous les autres.
		$isDelete = fn(array $gesture) => ($gesture['icon'] === 'trash');

		$gesturesOrdered = [
			...array_filter($gestures, fn(array $gesture) => $isDelete($gesture) === FALSE),
			...array_filter($gestures, $isDelete)
		];

		$h = '<div class="util-record-actions util-discs">';
			foreach($gesturesOrdered as $gesture) {
				$h .= \main\DesignUi::getDiscLink($gesture['label'], $gesture['icon'], $gesture['attributes']);
			}
		$h .= '</div>';

		return $h;

	}

	public function create(Product $eProduct, ?string $urlCreate = NULL, string $routeCreate = '/product/product:doCreate', array $profilesExcluded = [], ?string $autocomplete = NULL): \Panel {

		$eProduct->expects(['cCategory', 'cUnit', 'duplicateOf', 'variantOf', 'cProductVariant']);

		$eStructure = $eProduct['structure'];

		$form = new \util\FormUi();

		if($eProduct['profile'] === NULL) {

			if($autocomplete !== NULL) {
				$urlCreate ??= self::urlCreateAutocomplete($eStructure, $eProduct['name'] ?? '', $autocomplete, in_array(Product::COMPOSITION, $profilesExcluded) === FALSE);
			}

			return $this->createProfile($eProduct, $urlCreate, $profilesExcluded);

		}

		$isVariant = $eProduct['variantOf']->notEmpty();

		$h = $form->asteriskInfo();

		$h .= $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('duplicateOf', $eProduct['duplicateOf']);

		if($autocomplete !== NULL) {
			$h .= $form->hidden('autocomplete', $autocomplete);
		}

		$isFirstVariant = ($isVariant and $eProduct['variantOf']['variants'] === 0);

		if($isVariant) {

			$h .= $form->hidden('variantOf', $eProduct['variantOf']);

			// doCreateFirstVariant() lit le produit en `id`; doCreate() ne construit jamais `id`,
			// l'envoi reste le même dans les deux cas.
			if($isFirstVariant) {
				$h .= $form->hidden('id', $eProduct['variantOf']);
			}

		} else if($eProduct->exists()) {

			$h .= '<div class="util-block-info">';
				$h .= '<h3>'.s("Dupliquer un produit").'</h3>';
				$h .= '<p>'.s("Vous pouvez maintenant paramétrer le nouveau produit que vous vous apprêtez à créer sur la base de <u>{product}</u>.", ['product' => encode($eProduct['name'])]).'</p>';
			$h .= '</div>';

		}


		if($isVariant) {
			$h .= $form->hidden('profile', $eProduct['profile']);
			// Le radio caché et coché reste nécessaire : l'affichage des sections par
			// profil est du CSS sur :has(input[name=profile]:checked)
			$h .= $form->inputRadio('profile', $eProduct['profile'], attributes: ['checked' => 'checked', 'class' => 'hide']);
		} else {
			$h .= $form->dynamicGroup($eProduct, 'profile', function(\PropertyDescriber $d) use($profilesExcluded) {
				$d->values = array_diff_key($d->values, array_flip($profilesExcluded));
			});
		}

		if($isVariant === FALSE) {
			$h .= '<div data-profile="'.implode(' ', Product::getProfiles('distribution')).'">';
				$h .= $form->dynamicGroup($eProduct, 'distribution');
			$h .= '</div>';
		}

		if($isFirstVariant) {
			$h .= VariantUi::getFirstVariantOpen($form, $eProduct['variantOf']);
		}

		$h .= $form->dynamicGroups($eProduct, ['name*', 'reference'], [
			'reference' => VariantUi::relabelField($eProduct, 'reference')
		] + ($isFirstVariant ? ['name*' => VariantUi::renameField('new', s("Nom de la variante"))] : []));

		if(
			$isVariant === FALSE and
			$eProduct['cCategory']->notEmpty()
		) {
			$h .= $form->dynamicGroup($eProduct, 'category');
		}

		$h .= self::getUnitField($form, $eProduct);

		if($isVariant === FALSE) {
			$h .= '<div data-profile="'.implode(' ', Product::getProfiles('origin')).'">';
				$h .= $form->dynamicGroup($eProduct, 'origin');
			$h .= '</div>';
		}

		if($isVariant === FALSE) {

			$h .= '<div data-profile="'.implode(' ', Product::getProfiles('marks')).'">';
				$h .= new \structure\StructureUi()->getMarksFields($form, $eProduct);
			$h .= '</div>';

			$h .= $form->dynamicGroup($eProduct, 'vat');

		} else {
			$h .= $this->getFieldVatShared($form, $eProduct);
		}

		$h .= '<br/>';
		$h .= $this->getFieldDescription($form, $eProduct);

		$h .= '<br/>';
		$h .= $this->getFieldProfile($form, $eProduct, 'create');

		$h .= $this->getFieldPrices($form, $eProduct, 'create');

		if(
			$eProduct['duplicateOf']->notEmpty() and
			$isVariant === FALSE
		) {
			$h .= $this->getFieldAccounting($form, $eProduct);
		}

		if($eProduct['cProductVariant']->notEmpty()) {
			$h .= '<br/>';
			$h .= new VariantUi()->getDuplicateForm($form, $eProduct['cProductVariant']);
		}

		if($isFirstVariant) {
			$h .= VariantUi::getFirstVariantClose($form, $eProduct['variantOf']);
		}

		$footer = $form->group(
			content: $form->submit($isVariant ? s("Créer la variante") : s("Créer le produit"), $isFirstVariant ? [
				'data-label-create' => s("Créer la variante"),
				'data-label-attach' => s("Rattacher ce produit")
			] : [])
		);

		if($isVariant) {
			$subTitle = s("Variante de {value}", self::getVignette($eProduct['variantOf'], '1.4rem').' '.encode($eProduct['variantOf']['name']));
		} else if($eProduct['cProductVariant']->notEmpty()) {
			$subTitle = p("{value} variante", "{value} variantes", $eProduct['cProductVariant']->count());
		} else {
			$subTitle = NULL;
		}

		$attributes = ['id' => 'product-create', 'class' => 'panel-dialog product-write'];

		if($isVariant) {

			$title = $eProduct->exists() ? s("Dupliquer une variante") : s("Ajouter une variante");
			$documentTitle = $title;

			if($eProduct['hasVariantsOffer'] === FALSE) {
				$title .= implode('', \structure\StructureUi::getObserverEntries('getFeatureStampEntries', \structure\Structure::FEATURE_VARIANTS));
			}

		} else {
			$title = $eProduct->exists() ? s("Dupliquer un produit") : s("Ajouter un produit");
			$documentTitle = $title;
		}

		$route = $isFirstVariant ? '/product/product:doCreateFirstVariant' : $routeCreate;

		return new \Panel(
			id: 'panel-product-create',
			title: $title,
			documentTitle: $documentTitle,
			subTitle: $subTitle,
			dialogOpen: $form->openAjax($route, $attributes),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer
		);

	}

	public function createProfile(Product $eProduct, ?string $urlCreate = NULL, array $profilesExcluded = []): \Panel {

		$urlCreate ??= '/product/product:create?structure='.$eProduct['structure']['id'];

		$tiles = '';

		foreach(self::p('profile')->values as $profile => $value) {

			if(in_array($profile, $profilesExcluded)) {
				continue;
			}

			$examples = self::p('profile')->examples[$profile];

			$tile = self::getProfileIcon($profile);
			$tile .= '<div>'.$value.'</div>';
			if($examples) {
				$tile .= '<span>'.$examples.'</span>';
			}

			$tiles .= \main\DesignUi::getTileLink('a', $tile, attributes: ['href' => $urlCreate.(str_contains($urlCreate, '?') ? '&' : '?').'profile='.$profile]);

		}

		$h = \main\DesignUi::getTiles($tiles, ['touch', 'touch-equal', 'touch-large']);

		return new \Panel(
			id: 'panel-product-create',
			title: s("Ajouter un produit"),
			body: $h
		);

	}

	/**
	 * L'unité de vente, à la création comme à la modification : quand on la change, `Product.changeUnit()` réécrit les
	 * textes d'unité des prix et des quantités du formulaire (`getUnit()`).
	 */
	private static function getUnitField(\util\FormUi $form, Product $eProduct): string {

		return $form->dynamicGroup($eProduct, 'unit', VariantUi::relabelField($eProduct, 'unit', function(\PropertyDescriber $d) {
			$d->attributes += [
				'onchange' => 'Product.changeUnit(this, "product-unit")'
			];
		}));

	}

	public function update(Product $eProduct): \Panel {

		$form = new \util\FormUi();

		$isVariant = $eProduct['variantOf']->notEmpty();

		$h = '';

		$h .= $form->hidden('id', $eProduct['id']);

		if($isVariant) {
			// Le radio caché et coché reste nécessaire : l'affichage des sections par
			// profil est du CSS sur :has(input[name=profile]:checked)
			$h .= $form->inputRadio('profile', $eProduct['profile'], attributes: ['checked' => 'checked', 'class' => 'hide']);
		} else {
			$h .= '<div data-profile="'.implode(' ', Product::getProfiles('profile')).'">';
				$h .= $form->dynamicGroup($eProduct, 'profile');
			$h .= '</div>';
		}

		if($isVariant === FALSE) {
			$h .= '<div data-profile="'.implode(' ', Product::getProfiles('distribution')).'">';
				$h .= $form->dynamicGroup($eProduct, 'distribution');
			$h .= '</div>';
		}

		$h .= $form->dynamicGroup($eProduct, 'name');
		$h .= $form->dynamicGroup($eProduct, 'reference', VariantUi::relabelField($eProduct, 'reference'));

		if(
			$isVariant === FALSE and
			$eProduct['cCategory']->notEmpty()
		) {
			$h .= $form->dynamicGroup($eProduct, 'category');
		}

		$h .= self::getUnitField($form, $eProduct);

		if($isVariant === FALSE) {
			$h .= '<div data-profile="'.implode(' ', Product::getProfiles('origin')).'">';
				$h .= $form->dynamicGroup($eProduct, 'origin');
			$h .= '</div>';
		}

		if($isVariant === FALSE) {

			$h .= '<div data-profile="'.implode(' ', Product::getProfiles('marks')).'">';
				$h .= new \structure\StructureUi()->getMarksFields($form, $eProduct);
			$h .= '</div>';

			$h .= $form->dynamicGroup($eProduct, 'vat');

		} else {
			$h .= $this->getFieldVatShared($form, $eProduct);
		}

		$h .= '<br/>';
		$h .= $this->getFieldDescription($form, $eProduct);

		$h .= '<br/>';
		$h .= $this->getFieldProfile($form, $eProduct, 'update');

		$h .= $this->getFieldPrices($form, $eProduct, 'update');

		if($isVariant === FALSE) {
			$h .= $this->getFieldAccounting($form, $eProduct);
		}

		$h .= $form->group(
			content: $form->submit(s("Enregistrer"))
		);

		if($isVariant) {
			$subTitle = s("Variante de {value}", self::getVignette($eProduct['variantOf'], '1.4rem').' '.encode($eProduct['variantOf']['name']));
		} else {
			$subTitle = NULL;
		}

		return new \Panel(
			id: 'panel-product-update',
			title: $isVariant ? s("Modifier une variante") : s("Modifier un produit"),
			subTitle: $subTitle,
			dialogOpen: $form->openAjax('/product/product:doUpdate', ['id' => 'product-update', 'class' => 'panel-dialog product-write']),
			dialogClose: $form->close(),
			body: $h,
		);

	}

	public static function getFieldPriceSteps(\util\FormUi $form, Product $eProduct, string $for): string {

		if($for === 'pro') {
			$taxes = self::getProTaxes($eProduct);
		} else {
			$taxes = $eProduct['structure']->conf()['hasVat'] ? self::getTaxes($for) : '';
		}

		return self::getPriceStepsTable(
			$form,
			$for.'PriceSteps',
			$eProduct[$for.'PriceSteps'],
			$for.'Price',
			$for.'PriceDiscount',
			($for === 'pro' and $eProduct['proPackaging'] !== NULL) ? s("colis") : self::getUnit($eProduct, ref: FALSE),
			'€ '.$taxes.self::getUnit($eProduct, price: TRUE, ref: FALSE),
			($for === 'pro' and $eProduct->isProPriceIncluding()) ? $eProduct->getVatRate() : NULL
		);

	}

	/**
	 * La table et l'état vide sont tous deux rendus : c'est `priceStep.js:refreshContainer()` qui
	 * montre l'un ou l'autre selon le nombre de lignes, au rendu comme après chaque ajout.
	 *
	 * `$includingVatRate` dit que les paliers se saisissent toutes taxes comprises, à ce taux : ils
	 * s'affichent convertis, chacun avec le prix hors taxes qu'il enregistre.
	 */
	public static function getPriceStepsTable(\util\FormUi $form, string $property, array $steps, string $priceField, string $priceFieldDiscount, string $threshold, string $suffix, ?float $includingVatRate = NULL): string {

		\Asset::js('product', 'priceStep.js');

		$add = fn(string $ref, string $class) => '<a class="btn '.$class.'" data-ref="'.$ref.'" onclick="ProductPriceStep.add(this)">'.\Asset::icon('plus-circle').' '.s("Ajouter un palier").'</a>';


		// `onrender` et non `navigation.wakeup` : les deux panneaux s'ouvrent en couche ajax, où
		// l'événement de navigation ne repasse pas.
		$h = '<div class="product-price-steps" data-price-field="'.$priceField.'" data-price-field-discount="'.$priceFieldDiscount.'" data-max="'.ProductSetting::PRICE_STEPS_MAX.'" '.attr('onrender', 'ProductPriceStep.refreshContainer(this)').'>';

			$h .= '<div class="util-block" data-ref="table">';

				$h .= '<table class="table-unstyled product-price-steps-table">';

					$h .= '<thead><tr>';
						$h .= '<th class="product-price-steps-head">'.s("À partir de").'</th>';
						$h .= '<th class="product-price-steps-head">'.s("Prix unitaire").'</th>';
						$h .= '<th class="product-price-steps-head product-price-steps-gap">'.s("Écart").'</th>';
						$h .= '<th class="product-price-steps-head"></th>';
					$h .= '</tr></thead>';

					$h .= '<tbody data-ref="rows">';

						foreach($steps as $index => $step) {
							$h .= self::getPriceStepRow($form, $property, $index, $threshold, $suffix, $step, $includingVatRate);
						}

					$h .= '</tbody>';

				$h .= '</table>';

				$h .= $add('add', 'btn-sm btn-outline-primary');

			$h .= '</div>';

			// La règle du calcul ne paraît qu'ici : au-dessus d'une table peuplée, la colonne « Écart »
			// la montre mieux qu'une phrase ne la dit.
			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucune remise sur volume"),
				s("Le prix de chaque palier s'applique à toute la quantité commandée."),
				$add('addEmpty', 'btn-outline-primary'),
				attributes: ['class' => 'util-block-empty-field', 'data-ref' => 'empty']
			);

			// Le patron sert au javascript à ajouter une ligne : il porte l'index `{index}`, que
			// l'ajout remplace par un compteur. `ProductLib::checkPriceSteps()` retrie et resserre,
			// les trous d'index n'ont donc rien à dire.
			$h .= '<template data-ref="template">';
				$h .= self::getPriceStepRow($form, $property, '{index}', $threshold, $suffix, NULL, $includingVatRate);
			$h .= '</template>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les paliers d'un canal qui s'appliquent, dans la base où ils se saisissent.
	 */
	public static function getEffectivePriceStepsDisplayed(Product $eProduct, string $for): array {
		return self::getPriceStepsDisplayed($eProduct, $for, $eProduct->getEffectivePriceSteps($for));
	}

	/**
	 * Des paliers d'un canal, dans la base où ils se saisissent : ceux du canal pro se lisent toutes taxes
	 * comprises quand la structure saisit ainsi ses prix pro.
	 */
	public static function getPriceStepsDisplayed(Product $eProduct, string $for, array $steps): array {

		if($for === 'pro' and $eProduct->isProPriceIncluding()) {

			foreach($steps as $key => $step) {
				$steps[$key]['price'] = $eProduct->calcPriceIncludingVat($step['price']);
			}

		}

		return $steps;

	}

	/**
	 * La rangée large de la remise sur volume d'un public dans la fiche, un palier par ligne, rien quand aucun palier
	 * ne s'applique. Le seuil s'écrit comme sur les pastilles (getVolumeThreshold()), en colis quand le produit en a.
	 */
	public static function getPriceStepsPresentation(Product $eProduct, string $for, string $taxes): string {

		$steps = self::getEffectivePriceStepsDisplayed($eProduct, $for);

		if($steps === []) {
			return '';
		}

		$packaging = ($for === 'pro') ? $eProduct['proPackaging'] : NULL;

		$h = '';

		foreach($steps as $step) {
			$h .= '<div>'.\util\TextUi::money($step['price']).' '.$taxes.\product\UnitUi::getBy($eProduct['unit']).' '.self::getVolumeThreshold($step, $eProduct['unit'], $packaging).'</div>';
		}

		$label = ($for === 'private') ? s("Remise sur volume particulier") : s("Remise sur volume pro");

		return \main\DesignUi::getRecordItem($label, $h, class: 'util-record-item-wide');

	}

	public static function getPriceStepsGroupAttributes(Product $eProduct, string $for): array {

		return [
			'data-wrapper' => $for.'PriceSteps',
			'data-price-steps' => 'field',
			'data-price-steps-reference' => self::getPriceStepsIdentifier($eProduct, $for),
			'class' => $eProduct[$for.'PriceSteps'] ? '' : 'hide'
		];

	}

	public static function getPriceDiscountGroup(\util\FormUi $form, Product $eProduct, string $for): string {

		return $form->group(
			self::p($for.'PriceDiscount')->label,
			$form->dynamicField($eProduct, $for.'PriceDiscount'),
			[
				'data-wrapper' => $for.'PriceDiscount',
				'data-price-discount' => 'field',
				'data-price-discount-reference' => self::getPriceDiscountIdentifier($eProduct, $for),
				'class' => ($eProduct[$for.'PriceInitial'] ?? NULL) !== NULL ? '' : 'hide'
			]
		);

	}

	/** Le bouton et le groupe qu'il commande se retrouvent par cet identifiant, et lui seul. */
	public static function getPriceDiscountIdentifier(Product $eProduct, string $for): string {
		return ($eProduct['id'] ?? '').'-'.$for;
	}

	/** Le bouton « Prix remisé » et le groupe qu'il commande se retrouvent par cet identifiant. */
	public static function getPriceStepsIdentifier(Product $eProduct, string $for): string {
		return ($eProduct['id'] ?? '').'-'.$for.'-steps';
	}

	public static function getVolumes(array $steps, Unit $eUnit, ?float $packaging = NULL, bool $stacked = FALSE, ?float $appliedPrice = NULL): string {

		if($steps === []) {
			return '';
		}

		$h = '<div class="badges '.($stacked ? 'badges-stacked' : '').'">';

			foreach($steps as $step) {

				$isApplied = ($appliedPrice !== NULL and (float)$step['price'] === $appliedPrice);

				// `merchant.js:markPriceSteps()` retrouve la pastille par `[data-price]` pour y basculer
				// `badge-off` à chaque saisie : retirer l'attribut éteint la bascule sans rien casser ici.
				$h .= '<span class="badge badge-info '.(($appliedPrice === NULL or $isApplied) ? '' : 'badge-off').'" data-price="'.$step['price'].'">';
					// Le seuil et le prix sont deux morceaux : une pastille que sa colonne force à revenir à la ligne
					// (util-list-cards-inline au téléphone) se coupe d'abord entre eux.
					$h .= '<span>'.\Asset::icon('graph-down-arrow').' '.self::getVolumeThreshold($step, $eUnit, $packaging).'</span> ';
					$h .= '<span>'.self::getVolumePrice($step, $eUnit).'</span>';
				$h .= '</span>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le texte d'une pastille de palier, sans html : l'écran de vente de l'appareil le garde hors ligne et le pose tel
	 * quel, sans savoir formater une unité.
	 */
	public static function getVolumeText(array $step, Unit $eUnit, ?float $packaging = NULL): string {
		return self::getVolumeThreshold($step, $eUnit, $packaging).' '.self::getVolumePrice($step, $eUnit);
	}

	private static function getVolumeThreshold(array $step, Unit $eUnit, ?float $packaging): string {

		return s("dès {value}", ($packaging === NULL) ?
			UnitUi::getValue($step['from'], $eUnit) :
			UnitUi::getValue($step['from'], 'parcel'));

	}

	private static function getVolumePrice(array $step, Unit $eUnit): string {
		return \util\TextUi::money($step['price']).UnitUi::getBy($eUnit, short: TRUE);
	}

	public static function getDefaultPrivateStep(Product $eProduct): float {

		if($eProduct['unit']->empty()) {
			return 1;
		}

		return match($eProduct['unit']['fqn']) {

			'gram' => 100,
			'kg' => 0.5,
			default => 1,

		};

	}

	public static function getDefaultProStep(Product $eProduct): float {
		return 1;
	}

	/**
	 * Le multiple de vente que la fiche montre pour un public : aucun quand il vaut celui que le produit pose de
	 * lui-même, qui ne dit rien de plus que le prix.
	 */
	public static function getStepDisplayed(Product $eProduct, string $for): ?float {

		[$step, $stepDefault] = match($for) {
			'private' => [$eProduct['privateStep'], self::getDefaultPrivateStep($eProduct)],
			'pro' => [$eProduct['proStep'], self::getDefaultProStep($eProduct)],
		};

		if($step === NULL or (float)$step === (float)$stepDefault) {
			return NULL;
		}

		return (float)$step;

	}

	public static function getShippingName(): string {
		return s("Frais de livraison");
	}

	/**
	 * Le champ d'un prix pro, dans la base où la structure saisit ses prix pro, au taux du produit.
	 */
	public static function getProPriceInput(\util\FormUi $form, Product $eProduct, string $name, ?float $price, array $attributes, string $addons): string {

		return new PriceUi()->getInput($form, $name, $price, $eProduct->isProPriceIncluding() ? $eProduct->getVatRate() : NULL, ($name === 'proPrice') ? 'proPriceInput' : NULL, $attributes, $addons);

	}

	/**
	 * Un prix pro du produit à l'écran, dans la base où il se saisit, suivi de `$taxes` et `$unit` tels que
	 * l'écran les écrit. Saisi toutes taxes comprises, il porte dessous le prix hors taxes enregistré, qui est
	 * celui de la facture.
	 */
	public static function getProPriceValue(Product $eProduct, float $price, string $taxes, string $unit = '', bool $withoutDiscount = FALSE): string {

		// Un prix avant remise se barre ligne par ligne : barré d'un seul tenant, le trait d'un prix sur
		// deux lignes passe entre elles et ne touche que le hors taxes
		$strike = fn(string $value): string => $withoutDiscount ? '<span class="util-strikethrough">'.$value.'</span>' : $value;

		if($eProduct->isProPriceIncluding() === FALSE) {
			return $strike(\util\TextUi::money($price).$taxes.$unit);
		}

		$h = $strike(\util\TextUi::money($eProduct->calcPriceIncludingVat($price)).$taxes.$unit);
		$h .= '<div class="util-annotation">'.$strike(s("{value} HT", \util\TextUi::money($price)).$unit).'</div>';

		return $h;

	}

	/**
	 * L'unité d'un produit après une quantité, ou après un prix avec sa barre (« € HT / kg »). Sans unité, rien : ni la
	 * barre, ni le choix vide de la liste des unités (« < Non applicable > »). Dans le formulaire du produit, le texte se
	 * pose dans `data-ref="product-unit"`, que `Product.changeUnit()` réécrit par la même règle quand l'unité change, la
	 * barre lue sur `data-unit-before`. `$ref` à FALSE rend le texte seul, pour les paliers de prix, dont le rang modèle
	 * se recopie (`getPriceStepsTable()`).
	 */
	public static function getUnit(Product $eProduct, bool $price = FALSE, bool $ref = TRUE): string {

		$before = $price ? ' / ' : '';
		$text = $eProduct['unit']->empty() ? '' : $before.encode($eProduct['unit']['singular']);

		if($ref === FALSE) {
			return $text;
		}

		return '<span data-ref="product-unit"'.($price ? ' data-unit-before="'.$before.'"' : '').'>'.$text.'</span>';

	}

	/**
	 * Une quantité du formulaire du produit et le cadre de son unité, que `getUnit()` remplit. Sans unité, pas de cadre :
	 * vide, il se lirait comme un bord sans texte. `Product.changeUnit()` le retire du groupe ou l'y remet.
	 */
	public static function getUnitGroup(\util\FormUi $form, Product $eProduct, string $field): string {

		return $form->inputGroup(
			$field.($eProduct['unit']->empty() ? '' : $form->unit(self::getUnit($eProduct))),
			['data-ref' => 'product-unit-group']
		);

	}

	/**
	 * La base dans laquelle se lit un prix pro du produit, rien pour une structure sans TVA.
	 */
	public static function getProTaxes(Product $eProduct): string {

		if($eProduct->isProPriceIncluding()) {
			return s("TTC");
		} else if($eProduct['structure']->conf()['hasVat']) {
			return self::getTaxes('pro');
		} else {
			return '';
		}

	}

	// Le canal se nomme comme les colonnes du produit qu'il gouverne (`private`, `privatePrice`, `pro`, `proPrice`).
	public static function getTaxes(string $for): string {

		return match($for) {
			'private' => s("TTC"),
			'pro' => s("HT"),
		};

	}

	/**
	 * Le taux d'un produit tel qu'il s'affiche. `VAT_UNKNOWN` n'a pas de taux dans la grille d'un pays
	 * qui en publie une : il se montre comme un prix manquant de la liste des produits. `$asText` rend
	 * « ? » au lieu de l'icône, pour un champ `$form->fake()`, qui échappe sa valeur.
	 */
	public static function getVatRate(\structure\Structure $eStructure, int $vat, bool $asText = FALSE): string {

		$vatRate = ProductSetting::getVatRate($eStructure, $vat);

		if($vatRate === NULL) {
			return $asText ? '?' : \Asset::icon('question');
		}

		return s("{value} %", $vatRate);

	}

	/**
	 * Les taux de la grille de la structure, tels que les messages les écrivent, et le taux inconnu
	 * que le filtre retrouve pour le reparamétrer.
	 */
	private static function getVatSearch(\structure\Structure $eStructure): array {

		$values = [];

		foreach(ProductSetting::getVatRates($eStructure) as $vat => $vatRate) {
			// Un libellé d'option est du texte : pc() l'envelopperait d'un balisage que le select affiche tel quel
			$values[$vat] = ($vat === ProductSetting::VAT_UNKNOWN) ? s("À paramétrer") : s("{value} %", \util\TextUi::number($vatRate, NULL));
		}

		return $values;

	}

	/**
	 * Les taux de la grille de la structure (`ProductSetting::getVatRates()`), avec leur nom. Dans les
	 * DOM, le 2,1 % est le taux réduit et le 1,75 % le taux particulier (CGI, art. 296 et 296 bis).
	 */
	public static function getVat(\structure\Structure $eStructure, bool $short = FALSE): array {

		return match($eStructure->getVatZone()) {
			ProductSetting::VAT_ZONE_FR => [
				0 => $short ? s("0 %") : s("0 % - Pas de TVA"),
				1 => $short ? s("2.1 %") : s("2.1 % - Taux particulier"),
				2 => $short ? s("5.5 %") : s("5.5 % - Taux réduit"),
				3 => $short ? s("10 %") : s("10 % - Taux intermédiaire"),
				4 => $short ? s("20 %") : s("20 % - Taux normal"),
			],
			ProductSetting::VAT_ZONE_DOM => [
				0 => $short ? s("0 %") : s("0 % - Pas de TVA"),
				5 => $short ? s("1.75 %") : s("1.75 % - Taux particulier"),
				1 => $short ? s("2.1 %") : s("2.1 % - Taux réduit"),
				4 => $short ? s("8.5 %") : s("8.5 % - Taux normal"),
			],
			ProductSetting::VAT_ZONE_DOM_EXEMPT, ProductSetting::VAT_ZONE_FR_UNKNOWN => [
				0 => $short ? s("0 %") : s("0 % - Pas de TVA"),
			],
			ProductSetting::VAT_ZONE_BE => [
				100 => $short ? s("0 %") : s("0 % - Pas de TVA"),
				101 => $short ? s("6 %") : s("6 % - Taux réduit"),
				102 => $short ? s("12 %") : s("12 % - Taux intermédiaire"),
				103 => $short ? s("21 %") : s("21 % - Taux standard"),
			],
			NULL => [
				999 => $short ? s("0 %") : s("0 % - Pas de TVA"),
			],
		};

	}

	public static function getPriceStepsLink(string|int $identifier, bool $hasSteps): string {

		// Statique, donc hors du constructeur qui demande d'ordinaire la feuille : sans cet appel le
		// bouton sort non stylé sur les écrans qui n'ont pas chargé `product.css` par ailleurs.
		\Asset::css('product', 'product.css');

		$label = \Asset::icon('graph-down-arrow').' '.s("Remise sur volume");

		return '<a '.attrs([
			'class' => 'btn btn-xs btn-outline-primary product-price-steps-link',
			'onclick' => 'ProductPriceStep.switch("'.$identifier.'");',
			'data-visible' => $hasSteps ? '1' : '0',
			'data-price-steps-reference' => $identifier,
			'data-price-steps' => 'link'
		]).'>'.$label.'</a>';

	}

	private static function getPriceStepRow(\util\FormUi $form, string $property, string|int $index, string $threshold, string $suffix, ?array $step, ?float $includingVatRate): string {

		$name = $property.'['.$index.']';

		$h = '<tr>';

			$h .= '<td class="product-price-steps-cell">';
				$h .= $form->inputGroup(
					$form->number($name.'[from]', $step['from'] ?? NULL, ['step' => 0.01, 'min' => 0, 'oninput' => 'ProductPriceStep.refresh(this)']).
					// Un seuil sans unité n'a pas de cadre d'unité, qui resterait vide
					(($threshold === '') ? '' : $form->unit($threshold))
				);
			$h .= '</td>';

			$h .= '<td class="product-price-steps-cell">';

				$attributes = ['step' => 0.0001, 'min' => 0, 'oninput' => 'ProductPriceStep.refresh(this)'];

				if($includingVatRate === NULL) {

					$h .= $form->inputGroup(
						$form->number($name.'[price]', $step['price'] ?? NULL, $attributes).
						$form->unit($suffix)
					);

				} else {

					$price = ($step === NULL) ? NULL : (float)$step['price'];

					$h .= $form->inputGroup(
						$form->number($name.'[price]', ($price === NULL) ? NULL : including_from_excluding_price($price, $includingVatRate), $attributes + new PriceUi()->getIncludingAttributes($includingVatRate)).
						$form->unit($suffix)
					);
					$h .= new PriceUi()->getIncludingInfo($price);

				}

			$h .= '</td>';

			$h .= '<td class="product-price-steps-cell product-price-steps-gap" data-ref="gap"></td>';

			$h .= '<td class="product-price-steps-cell">';
				$h .= '<a class="btn btn-only-icon btn-sm btn-outline-danger" onclick="ProductPriceStep.remove(this)">'.\Asset::icon('x-lg').'</a>';
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	private function getFieldDescription(\util\FormUi $form, Product $eProduct): string {

		$h = '';
		$h .= '<h3>'.s("Description").'</h3>';
		$h .= '<div class="util-block">';
			$h .= $form->dynamicGroups($eProduct, ['additional', 'description'], [
				'description' => VariantUi::relabelField($eProduct, 'description', function(\PropertyDescriber $d) use($eProduct) {
					$d->options = ['draftIn' => $eProduct['structure']] + ($d->options ?? []);
				})
			]);
		$h .= '</div>';

		return $h;

	}

	private function getFieldProfile(\util\FormUi $form, Product $eProduct, string $for): string {

		$h = '';

		$h .= '<div class="product-write-details" data-profile="'.implode(' ', Product::getProfiles('characteristics')).'">';

			$h .= '<h3>'.s("Caractéristiques").'</h3>';

			$h .= '<div class="util-block">';

				$h .= '<div data-profile="'.implode(' ', Product::getProfiles('compositionVisibility')).'">';
					$h .= $form->dynamicGroup($eProduct, 'compositionVisibility*', VariantUi::relabelField($eProduct, 'compositionVisibility'));
				$h .= '</div>';

				if($eProduct['variantOf']->empty()) {

					$h .= '<div data-profile="'.implode(' ', Product::getProfiles('plant')).'">';

						$h .= $form->group(
							self::p('plant')->label,
							$form->dynamicField($eProduct, 'plant', function($d) {
								$d->autocompleteDispatch = '#product-update';
							})
						);

					$h .= '</div>';

				}

				// Le blocage des commandes ne se règle que sur un produit qui existe : à la création,
				// le producteur nomme son produit, il ne pèse pas encore ses contraintes de
				// fabrication. Sur une variante, il vient du principal, comme l'espèce.
				$properties = ($for === 'create' or $eProduct['variantOf']->notEmpty()) ?
					['variety', 'packaging', 'ingredients', 'frozen', 'allergens'] :
					['variety', 'packaging', 'preparationDays', 'ingredients', 'frozen', 'allergens'];

				foreach($properties as $property) {

					$h .= '<div data-profile="'.implode(' ', Product::getProfiles($property)).'">';
						$h .= $form->dynamicGroup($eProduct, $property);
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/** Le taux de TVA d'une variante est celui de la famille : montré, jamais posté. */
	private function getFieldVatShared(\util\FormUi $form, Product $eProduct): string {

		if($eProduct['structure']->conf()['hasVat'] === FALSE) {
			return '';
		}

		return $form->group(
			self::p('vat')->label,
			$form->fake(self::getVatRate($eProduct['structure'], $eProduct['vat'], asText: TRUE))
		);

	}

	private function getFieldPrices(\util\FormUi $form, Product $eProduct, string $for): string {

		// Prix de famille : sur une variante en prix commun, prix et canaux de vente vivent
		// sur le principal — la section entière disparaît, comme les champs inféodés
		if(
			$eProduct['variantOf']->notEmpty() and
			$eProduct['variantOf']['priceMode'] === Product::SHARED
		) {
			return '';
		}
		// `ModulePage::quick()` rend ces deux champs seuls, sans passer par ici : le défaut se pose
		// donc aussi dans leur describer, sinon l'édition rapide lève sur une propriété non posée.
		$eProduct['displayPriceSteps'] = ($for === 'update');

		// En prix par variante, le prix du principal ne se vend jamais : il ne sert qu'à
		// l'unification. Ces propriétés quittent aussi getPropertiesUpdate() (Product.l.php).
		// Le panneau de création partage cette méthode, et son élément porte encore l'id du
		// produit dupliqué (page/product.p.php, branche ?from=, qui ne l'écarte pas).
		if(
			$for === 'update' and
			$eProduct['variantOf']->empty() and
			$eProduct['variants'] > 0 and
			$eProduct['priceMode'] === Product::VARIANT
		) {
			return '';
		}

		$h = '<br/>';

		$h .= '<h3>'.s("Prix").'</h3>';

		// Un seul bloc pour les deux profils : le refus `proOrPrivate.check` se pose sous la règle qu'il
		// rappelle, et Lime.Alert.revealError() ne fait défiler que vers le premier bloc en faute.
		if($for === 'create') {
			$h .= '<div class="util-block-info" data-profile="'.implode(' ', Product::COMPOSED).'" data-wrapper="proOrPrivate">';
				$h .= '<div data-profile="'.Product::COMPOSITION.'">'.s("Un produit composé peut être vendu soit aux particuliers, soit aux professionnels, mais pas simultanément aux deux. Le choix que vous faites maintenant ne pourra pas être modifié par la suite, et votre produit ne pourra être composé que de produits également vendus à ce type de clientèle.").'</div>';
				$h .= '<div data-profile="'.Product::BASKET.'">'.s("Vous vendez un panier soit aux particuliers, soit aux professionnels, pas aux deux. Vous ne pourrez plus changer ce choix ensuite, et vous composerez le panier avec des produits vendus à la même clientèle.").'</div>';
			$h .= '</div>';
		}

		// Le refus `proOrPrivatePrice.empty` se pose sous la règle qu'il rappelle, comme `proOrPrivate.check` (glaçon du 2026-12-06)
		$h .= \main\DesignUi::getCallout('info', s("Pour une vente aux particuliers et si aucun prix de vente n'a été saisi, le prix de vente pro augmenté de la TVA sera utilisé dans ce cas, et vice-versa pour une vente aux professionnels. Ces données de base pourront toujours être personnalisées pour chaque client et vente."), attributes: ['data-not-profile' => implode(' ', Product::COMPOSED), 'data-wrapper' => 'proOrPrivatePrice']);

		$h .= \main\DesignUi::getCallout('info', s("Les prix de base que vous donnez à vos produits ne sont pas prioritaires par rapport aux prix indiqués dans les catalogues et aux prix personnalisés de vos clients (<link>en savoir plus</link>).", ['link' => \learning\HelpUi::getLinkOpening(\learning\HelpUi::url('gestion-prix'))]), 'hide-panel-out mb-2');

		$h .= '<br/>';

		if(
			$for === 'create' or
			$eProduct->isComposed() === FALSE or
			$eProduct['private']
		) {
			$h .= self::getFieldPrivate($form, $eProduct, $for);
		}

		if(
			$for === 'create' or
			$eProduct->isComposed() === FALSE or
			$eProduct['pro']
		) {
			$h .= self::getFieldPro($form, $eProduct, $for);
		}

		if($for === 'update') {
			$h .= $form->dynamicGroup($eProduct, 'discountable');
		}

		$h .= '<br/>';

		return $h;

	}

	private static function getFieldPro(\util\FormUi $form, Product $eProduct, string $for): string {

		$h = '<div class="util-block product-write-pro '.(($for === 'create' or $eProduct['pro']) ? '' : 'product-write-off').'" data-wrapper="'.'pro'.'-block">';

			$h .= $form->group(
				'<h4>'.self::p('pro')->label.'</h4>',
				($for === 'create' or $eProduct->isComposed() === FALSE) ? $form->dynamicField($eProduct, 'pro') : ''
			);

			$h .= $form->group(
				s("Prix de base"),
				$form->dynamicField($eProduct, 'proPrice'),
				['data-wrapper' => 'proPrice']
			);

			$h .= self::getPriceDiscountGroup($form, $eProduct, 'pro');

			if($eProduct['displayPriceSteps']) {

				$h .= $form->group(
					self::p('proPriceSteps')->label,
					self::getFieldPriceSteps($form, $eProduct, 'pro'),
					self::getPriceStepsGroupAttributes($eProduct, 'pro')
				);

			}

			$h .= '<div data-profile="'.implode(' ', Product::getProfiles('proPackaging')).'">';
				$h .= $form->group(
					s("Colis de base"),
					self::getUnitGroup($form, $eProduct, $form->dynamicField($eProduct, 'proPackaging'))
				);
			$h .= '</div>';

			if($for === 'update') {

				$h .= $form->group(
					self::p('proStep')->label,
					self::getUnitGroup($form, $eProduct, $form->dynamicField($eProduct, 'proStep', function($d) {
						$d->placeholder = 1;
					})).$form->info(s("Les quantités achetées par les clients dans les boutiques en ligne seront un multiple de cette valeur si vous n'avez pas défini de colis de base."))
				);

			}

		$h .= '</div>';

		return $h;

	}

	private static function getFieldPrivate(\util\FormUi $form, Product $eProduct, string $for): string {

		$h = '<div class="util-block product-write-private '.(($for === 'create' or $eProduct['private']) ? '' : 'product-write-off').'" data-wrapper="'.'private'.'-block">';

			$h .= $form->group(
				'<h4>'.self::p('private')->label.'</h4>',
				($for === 'create' or $eProduct->isComposed() === FALSE) ? $form->dynamicField($eProduct, 'private') : ''
			);

			$h .= $form->group(
				s("Prix de base"),
				$form->dynamicField($eProduct, 'privatePrice'),
				['data-wrapper' => 'privatePrice']
			);

			$h .= self::getPriceDiscountGroup($form, $eProduct, 'private');

			if($eProduct['displayPriceSteps']) {

				$h .= $form->group(
					self::p('privatePriceSteps')->label,
					self::getFieldPriceSteps($form, $eProduct, 'private'),
					self::getPriceStepsGroupAttributes($eProduct, 'private')
				);

			}

			if($for === 'update') {

				$h .= $form->group(
					self::p('privateStep')->label,
					self::getUnitGroup($form, $eProduct, $form->dynamicField($eProduct, 'privateStep', function($d) use($eProduct) {
						if($eProduct->offsetExists('id')) {
							$d->placeholder = self::getDefaultPrivateStep($eProduct);
						}
					})).$form->info(s("Les quantités achetées par les clients dans les boutiques en ligne seront un multiple de cette valeur."))
				);

			}

		$h .= '</div>';

		return $h;

	}

	public function updateAccount(\structure\Structure $eStructure, \Collection $cProduct): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/product/product:doUpdateAccountCollection', ['id' => 'product-update-account']);

			$h .= $this->getFieldAccounting($form, new Product(['structure' => $eStructure, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL, 'accountNumbersByProfile' => []]));

			foreach($cProduct as $eProduct) {
				$h .= $form->hidden('ids[]', $eProduct['id']);
			}

			$h .= $form->submit(s("Enregistrer"), ['data-waiter' => s("Enregistrement en cours...")]);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-product-update-account',
			title: s("Numéro de compte des produits sélectionnés"),
			body: $h
		);

	}

	private function getFieldAccounting(\util\FormUi $form, Product $eProduct): string {

		if(
			\structure\StructureSetting::hasAccountingApp() === FALSE or
			($eProduct['structure']->hasAccounting() and $eProduct->acceptUpdateAccounting() === FALSE)
		) {
			return '';
		}

		$h = '<br/>';
		$h .= '<h3><span class="badge badge-accounting">'.s("Comptabilité").'</span></h3>';

		if($eProduct['structure']->hasAccounting() === FALSE) {
			$h .= '<div class="util-block-info">'.s("Pour utiliser cette fonctionnalité, activez le module de gestion !").'</div>';
		} else {

			$h .= '<div class="util-block">';

				$genericLabel = s("Numéro de compte");
				$specificLabel = s("Vente aux clients particuliers");

				$hasProAccount = $eProduct['proAccountNumber'] !== NULL;

				// Le compte que la configuration donne au type du produit s'annonce dans le champ vide,
				// pour chaque type, puisque le type se change dans le même formulaire (`Product.changeProfile()`)
				$placeholders = [];

				foreach($eProduct['accountNumbersByProfile'] as $profile => $accountNumbers) {
					foreach($accountNumbers as $property => $accountNumber) {
						if($accountNumber !== NULL) {
							$placeholders[$property][$profile] = s("{value} par défaut", $accountNumber);
						}
					}
				}

				$placeholder = function(\PropertyDescriber $d, string $property) use($eProduct, $placeholders) {

					$d->attributes['data-account'] = $property;

					if(array_key_exists($property, $placeholders) === FALSE) {
						return;
					}

					$d->attributes['data-placeholders'] = json_encode($placeholders[$property]);
					$d->attributes['data-placeholder-default'] = $d->placeholder;

					if(array_key_exists($eProduct['profile'], $placeholders[$property])) {
						$d->placeholder = $placeholders[$property][$eProduct['profile']];
					}

				};

				$h .= $form->group(
					'<span data-field-label="privateAccountNumber">'.($hasProAccount ? $specificLabel : $genericLabel).'</span>',
					$form->dynamicField($eProduct, 'privateAccountNumber', fn($d) => $placeholder($d, 'privateAccountNumber')).
					'<div class="form-info product-write-pro">'.$form->checkbox('accountDissociation', '1', [
						'callbackLabel' => fn($input) => $input.' '.s("Dissocier le numéro de compte pour la vente aux particuliers et aux professionnels"),
						'onclick' => 'Product.accountDissociation()',
						'data-field-account-generic-label' => $genericLabel,
						'data-field-account-specific-label' => $specificLabel,
						'checked' => $hasProAccount,
					]).'</div>',
					['data-wrapper' => 'privateAccountNumber']
				);

				$h .= '<div data-field="proAccountNumber" class="product-write-pro '.($hasProAccount ? '' : 'hide').'">'.$form->group(
					s("Vente aux clients professionnels"),
					$form->dynamicField($eProduct, 'proAccountNumber', fn($d) => $placeholder($d, 'proAccountNumber')),
						['data-wrapper' => 'proAccountNumber']
				).'</div>';


			$h .= '</div>';

		}

		return $h;

	}

	public static function getFrozenIcon(): string {
		return \Asset::icon('snow', ['style' => 'color: dodgerblue']);
	}

	public static function getPreparationField(\util\FormUi $form, Product $eProduct): string {

		$times = [];

		foreach(range(6, 23) as $hour) {
			$times[sprintf('%02d:00:00', $hour)] = s("à {value}", sprintf('%02d:00', $hour));
		}

		$times['23:59:00'] = s("à {value}", '23:59');

		return $form->inputGroup(
			$form->number('preparationDays', $eProduct['preparationDays'], ['min' => 0, 'placeholder' => s("Aucun"), 'oninput' => 'Product.changePreparationDays(this)']).
			$form->addon(s("jours avant la livraison")).
			$form->select('preparationTime', $times, $eProduct['preparationTime'] ?? '23:59:00', ['required' => TRUE, 'class' => ($eProduct['preparationDays'] === NULL) ? 'hide' : ''])
		);

	}

	/**
	 * Le libellé d'une propriété hors formulaire. Ceux de `name` et `reference` sont des
	 * closures, pour que la zone d'édition en ligne d'une variante dise « de la variante »
	 * comme son formulaire : FormUi::quick() lit le describer du module et ne passe jamais
	 * par relabelField(). Form.u.php les résout seul (:250, :386), un affichage nu non.
	 */
	public static function getPropertyLabel(string $property, Product $eProduct): string {

		$label = self::p($property)->label;

		return is_closure($label) ? $label($eProduct) : $label;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Product::model()->describer($property, [
			'category' => s("Catégorie"),
			'vignette' => s("Vignette"),
			'name' => fn(Product $eProduct) => $eProduct['variantOf']->notEmpty() ? s("Nom de la variante") : s("Nom du produit"),
			'reference' => fn(Product $eProduct) => $eProduct['variantOf']->notEmpty() ? s("Référence de la variante") : s("Référence du produit"),
			'additional' => s("Complément d'information"),
			'plant' => s("Espèce"),
			'variety' => s("Variété"),
			'frozen' => s("Surgelé").'  '.self::getFrozenIcon(),
			'ingredients' => s("Composition"),
			'packaging' => s("Conditionnement"),
			'preparationDays' => s("Blocage des commandes"),
			'preparationTime' => s("Heure du blocage des commandes"),
			'allergens' => s("Allergènes"),
			'profile' => s("Type"),
			'distribution' => s("Distribution"),
			'origin' => s("Origine"),
			'description' => s("Présentation du produit"),
			'structure' => s("Ferme"),
			'unit' => s("Unité de vente"),
			'private' => s("Vente aux clients particuliers"),
			'privatePrice' => s("Prix particulier"),
			'privatePriceInitial' => s("Prix particulier de base"),
			'privatePriceDiscount' => s("Prix particulier remisé"),
			'privateStep' => s("Multiple de vente"),
			'privatePriceSteps' => s("Remise sur volume"),
			'pro' => s("Vente aux clients professionnels"),
			'proPrice' => s("Prix professionnel"),
			'proPriceInitial' => s("Prix professionnel de base"),
			'proPriceDiscount' => s("Prix professionnel remisé"),
			'proPackaging' => s("Colis de base"),
			'proStep' => s("Multiple de vente"),
			'proPriceSteps' => s("Remise sur volume"),
			'compositionVisibility' => s("Affichage de la composition aux clients"),
			'vat' => s("Taux de TVA"),
			'discountable' => s("Voulez-vous appliquer les remises commerciales paramétrées pour vos clients et vos ventes à ce produit ?"),
			'statut' => s("Statut"),
			'proAccountNumber' => s("Numéro de compte pour professionnels"),
			'privateAccountNumber' => s("Numéro de compte pour particuliers"),
		]);

		switch($property) {

			case 'id' :
				new ProductUi()->query($d);
				break;

			case 'additional' :
				$d->placeholder = s("Ex. : calibrage, lot, version...");
				$d->labelAfter = \util\FormUi::info(s("Le complément d'information est affiché sur les factures."));
				break;

			case 'category' :
				$d->placeholder = s("Non catégorisé");
				$d->field = 'radio';
				$d->values = fn(Product $e) => $e['cCategory'] ?? $e->expects(['cCategory']);
				$d->attributes = [
					'columns' => 2,
				];
				break;

			// `dynamicField()` appelle la fermeture par `Closure::call()`, qui rebase la portée : la classe est nommée, jamais `self::`.
			case 'preparationDays' :
				$d->wrapper = 'preparationDays preparationTime';
				$d->labelAfter = \util\FormUi::info(s("Jusqu'à quand vos clients peuvent commander ce produit sur une boutique en ligne. Sans effet sur les ventes en continu, qui n'annoncent pas de livraison."));
				$d->field = fn(\util\FormUi $form, Product $e) => ProductUi::getPreparationField($form, $e);
				break;

			case 'reference' :
				$d->placeholder = s("Uniquement des caractères alphanumériques et tirets");
				$d->prepend = '#';
				$d->after = \util\FormUi::info(s("La référence est facultative, mais si vous l'indiquez, elle doit être différente pour chaque produit"));
				break;

			case 'profile' :
				$d->field = function(\util\FormUi $form, Product $eProduct) use ($d) {

					$h = '<a data-dropdown="bottom-start" class="btn btn-outline-primary dropdown-toggle" data-dropdown-hover="true">';
						$h .= ProductUi::getProfileIcon($eProduct['profile']).'  ';
						$h .= $form->inputRadio('profile', $eProduct['profile'], attributes: ['checked' => 'checked', 'class' => 'hide']);
						$h .= '<span class="product-profile-name">'.$d->values[$eProduct['profile']].'</span>';
					$h .= '</a>';
					$h .= ProductUi::getProfileDropdown($eProduct, fn($h) => attr('onclick', 'Product.changeProfile(this)'), $d->values);

					if($eProduct->exists() === FALSE) {
						$h .= '<div class="mt-1" data-profile="'.Product::COMPOSITION.'">';
							$h .= '<div class="util-block-info">';
								$h .= '<h3>'.s("Qu'est-ce qu'un produit composé ?").'</h3>';
								$h .= '<p>'.s("Un produit composé rassemble plusieurs autres produits. Cela peut être par exemple un colis, un coffret, un bouquet de fleurs que vous cultivez, une cagette de légumes pour la ratatouille...").'</p>';
							$h .= '</div>';
						$h .= '</div>';
						$h .= '<div class="mt-1" data-profile="'.Product::BASKET.'">';
							$h .= '<div class="util-block-info">';
								$h .= '<h3>'.s("Qu'est-ce qu'un panier ?").'</h3>';
								$h .= '<p>'.s("Le contenu d'un panier change à chaque livraison. Vous visualisez en un coup d'oeil les compositions passées et vous pouvez facilement composer un panier diversifié en tenant compte de votre stock et des semaines précédentes !").'</p>';
							$h .= '</div>';
						$h .= '</div>';
					}

					return $h;
					
				};

				$d->values = [
					Product::PLANT => s("Produit d'origine végétale"),
					Product::ANIMAL => s("Produit d'origine animale"),
					Product::FOOD => s("Produit alimentaire transformé"),
					Product::PRODUCT => s("Produit non alimentaire"),
					Product::COMPOSITION => s("Produit composé"),
					Product::BASKET => s("Panier"),
					Product::OTHER => s("Autre produit"),
					Product::SERVICE => s("Prestation de service"),
					Product::SHIPPING => s("Frais de livraison"),
				];

				$d->examples = [
					Product::PLANT => s("Fruit, légume, fleur, plant..."),
					Product::ANIMAL => s("Viande, oeuf, lait, animal vivant..."),
					Product::FOOD => s("Pain, crèmerie, confiture..."),
					Product::PRODUCT => s("Savon, lessive..."),
					Product::COMPOSITION => s("Colis, coffret, bouquet de fleurs..."),
					Product::BASKET => s("Change à chaque livraison"),
					Product::OTHER => NULL,
					Product::SERVICE => NULL,
					Product::SHIPPING => NULL,
				];

				$d->icons = [
					Product::PLANT => \Asset::icon('leaf'),
					Product::ANIMAL => \Asset::icon('egg'),
					Product::FOOD => \Asset::icon('fork-knife'),
					Product::PRODUCT => \Asset::icon('box'),
					Product::COMPOSITION => \Asset::icon('puzzle-fill'),
					Product::BASKET => \Asset::icon('basket2-fill'),
					Product::OTHER => \Asset::icon('three-dots'),
					Product::SERVICE => \Asset::icon('hand-thumbs-up-fill'),
					Product::SHIPPING => \Asset::icon('truck'),
				];
				break;

			case 'plant' :
				$d->autocompleteBody = function(\util\FormUi $form, Product $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']['id']
					];
				};
				new \plant\PlantUi()->query($d);
				break;

			case 'variety' :
				$d->placeholder = s("Ex. : Chérie");
				break;

			case 'frozen' :
				$d->field = 'switch';
				break;

			case 'unit' :
				$d->values = fn(Product $e) => isset($e['cUnit']) ? UnitUi::getField($e['cUnit']) : $e->expects(['cUnit']);
				$d->attributes = ['group' => TRUE];
				$d->placeholder = s("&lt; Non applicable &gt;");
				// L'unité se change depuis la liste des variantes : la tête dit laquelle
				$d->quickTitle = fn(Product $e) => $e->getName();
				break;

			case 'status' :
				$d->values = [
					Product::ACTIVE => s("Activé"),
					Product::INACTIVE => s("Désactivé"),
					Product::DELETED => s("Supprimé"),
				];
				break;

			case 'private' :
			case 'pro' :
				$d->field = 'switch';
				$d->attributes += [
					'onchange' => 'Product.changeType(input, "'.$property.'")'
				];
				break;

			case 'privateStep' :
				$d->attributes += [
					'disabled' => function(\util\FormUi $form, Product $e) {
						return $e['private'] ? NULL : 'disabled';
					}
				];
				// Le libellé est celui des deux multiples, que le formulaire range sous leur clientèle
				$d->quickTitle = s("Multiple de vente aux particuliers");
				$d->quickTitleIsLabel = TRUE;
				break;

			case 'privatePriceDiscount' :

				$d->field = function(\util\FormUi $form, Product $e) {

					$taxes = $e['structure']->conf()['hasVat'] ? ProductUi::getTaxes('private') : '';
					$suffix = '€ '.$taxes.ProductUi::getUnit($e, price: TRUE);

					$identifier = ProductUi::getPriceDiscountIdentifier($e, 'private');

					return $form->inputGroup(
						$form->number('privatePriceDiscount', ($e['privatePriceInitial'] ?? NULL) !== NULL ? $e['privatePrice'] ?? '' : '', [
							'step' => 0.0001,
							'disabled' => $e['private'] ? NULL : 'disabled'
						]).
						$form->unit($suffix).
						$form->addon(new PriceUi()->getDiscountTrashAddon($identifier))
					);

				};
				break;

			case 'privatePrice' :

				// Le prix se change depuis la liste des produits ou des variantes : la tête dit lequel
				$d->quickTitle = fn(Product $e) => $e->getName();

				$d->field = function(\util\FormUi $form, Product $e) {

					$e['displayPriceSteps'] ??= FALSE;

					$taxes = $e['structure']->conf()['hasVat'] ? ProductUi::getTaxes('private') : '';
					$suffix = '€ '.$taxes.ProductUi::getUnit($e, price: TRUE);

					$price = ($e['privatePriceInitial'] ?? NULL) !== NULL ? $e['privatePriceInitial'] : $e['privatePrice'] ?? '';
					$priceDiscount = ($e['privatePriceInitial'] ?? NULL) !== NULL ? $e['privatePrice'] ?? '' : '';

					// Un prix remisé à 0 € reste une remise à afficher
					$hasDiscountPrice = ($priceDiscount !== '');

					$identifier = ProductUi::getPriceDiscountIdentifier($e, 'private');

					$h = $form->inputGroup(
												$form->number('privatePrice', $price, [
							'step' => 0.0001,
							'onfocus' => 'this.select()',
							'disabled' => $e['private'] ? NULL : 'disabled'
						]).
						$form->unit($suffix),
					);
					// Les deux boutons partagent le même `field-action` : ils règlent tous deux ce que
					// vaut ce prix, et deux rangées de boutons sous un champ se liraient comme deux
					// sujets.
					$h .= \util\FormUi::getFieldAction(
						new PriceUi()->getDiscountLink($identifier, hasDiscountPrice: $hasDiscountPrice)
						.($e['displayPriceSteps'] ? ProductUi::getPriceStepsLink(ProductUi::getPriceStepsIdentifier($e, 'private'), (bool)$e['privatePriceSteps']) : '')
					);

					// Le quick ne rend que la propriété qu'on lui demande, mais il construit aussi
					// `privatePriceDiscount` : sans son champ, le bouton « Remiser » n'ouvre rien et le
					// prix remisé arrive vide à `build()`, qui le lit comme une remise à 0 €.
					if($e->isQuick()) {
						$h .= ProductUi::getPriceDiscountGroup($form, $e, 'private');
					}

					return $h;

				};

				$d->attributes += [
					'disabled' => function(\util\FormUi $form, Product $e) {
						return $e['private'] ? NULL : 'disabled';
					}
				];
				break;

			case 'proPackaging' :
			case 'proStep' :
				$d->attributes += [
					'disabled' => function(\util\FormUi $form, Product $e) {
						return $e['pro'] ? NULL : 'disabled';
					}
				];
				// Le colis de base garde son libellé, seul de ce nom au formulaire ; le multiple partage le sien avec celui des particuliers
				if($property === 'proStep') {
					$d->quickTitle = s("Multiple de vente aux professionnels");
					$d->quickTitleIsLabel = TRUE;
				}
				break;

			case 'proPriceDiscount' :

				$d->field = function(\util\FormUi $form, Product $e) {

					$suffix = '€ '.ProductUi::getProTaxes($e).ProductUi::getUnit($e, price: TRUE);

					$identifier = ProductUi::getPriceDiscountIdentifier($e, 'pro');

					$priceDiscount = ($e['proPriceInitial'] ?? NULL) !== NULL ? $e['proPrice'] : NULL;

					return ProductUi::getProPriceInput($form, $e, 'proPriceDiscount', $priceDiscount, [
						'step' => 0.0001,
						'disabled' => $e['pro'] ? NULL : 'disabled'
					], $form->unit($suffix).$form->addon(new PriceUi()->getDiscountTrashAddon($identifier)));

				};
				break;

			case 'proPrice' :

				// Comme le prix particulier
				$d->quickTitle = fn(Product $e) => $e->getName();

				$d->field = function(\util\FormUi $form, Product $e) {

					$e['displayPriceSteps'] ??= FALSE;

					$suffix = '€ '.ProductUi::getProTaxes($e).ProductUi::getUnit($e, price: TRUE);

					$price = ($e['proPriceInitial'] ?? NULL) !== NULL ? $e['proPriceInitial'] : $e['proPrice'] ?? NULL;

					// Un prix remisé à 0 € reste une remise à afficher
					$hasDiscountPrice = (($e['proPriceInitial'] ?? NULL) !== NULL and $e['proPrice'] !== NULL);

					$identifier = ProductUi::getPriceDiscountIdentifier($e, 'pro');

					$h = ProductUi::getProPriceInput($form, $e, 'proPrice', $price, [
						'step' => 0.0001,
						'onfocus' => 'this.select()',
						'disabled' => $e['pro'] ? NULL : 'disabled'
					], $form->unit($suffix));

					// Les deux boutons partagent le même `field-action` : ils règlent tous deux ce que
					// vaut ce prix, et deux rangées de boutons sous un champ se liraient comme deux
					// sujets.
					$h .= \util\FormUi::getFieldAction(
						new PriceUi()->getDiscountLink($identifier, hasDiscountPrice: $hasDiscountPrice)
						.($e['displayPriceSteps'] ? ProductUi::getPriceStepsLink(ProductUi::getPriceStepsIdentifier($e, 'pro'), (bool)$e['proPriceSteps']) : '')
					);

					// Le quick ne rend que la propriété qu'on lui demande, mais il construit aussi
					// `proPriceDiscount` : sans son champ, le bouton « Remiser » n'ouvre rien et le
					// prix remisé arrive vide à `build()`, qui le lit comme une remise à 0 €.
					if($e->isQuick()) {
						$h .= ProductUi::getPriceDiscountGroup($form, $e, 'pro');
					}

					return $h;

				};

				$d->attributes += [
					'disabled' => function(\util\FormUi $form, Product $e) {
						return $e['pro'] ? NULL : 'disabled';
					}
				];
				break;

			case 'organic' :
				$d->field = 'select';
				$d->values = self::getOrganic();
				break;

			case 'qualities' :
				$d->values = self::getQualitiesLabels();
				$d->field = fn(\util\FormUi $form, Product $e) => $form->checkboxes('qualities[]', $d->values, $e['qualities'] ?? [], ['all' => FALSE, 'columns' => 3]);
				break;

			case 'compositionVisibility' :
				$d->values = [
					Product::PUBLIC => s("Visible").'  <span class="color-muted"><small>'.s("La composition du produit est affichée aux clients").'</small></span>',
					Product::PRIVATE => s("Cachée").'  <span class="color-muted"><small>'.s("Les clients ne voient pas la composition du produit").'</small></span>'
				];
				$d->default = Product::PRIVATE;
				$d->required = TRUE;
				break;

			case 'distribution' :
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = [
					Product::PRODUCTION => s("Votre production"),
					Product::RESALE => s("Produit en achat-revente"),
				];
				$d->shortValues = [
					Product::PRODUCTION => s("Production"),
					Product::RESALE => s("Achat-revente"),
				];
				break;

			case 'discountable' :
				$d->field = 'yesNo';
				$d->after = \util\FormUi::info(s("La modification de ce paramètre n'est pas rétroactive."));
				break;

			case 'origin' :
				$d->attributes = [
					'placeholder' => s("Ex. : Ferme d'à côté (63)"),
				];
				break;

			case 'vat' :
				$d->field = 'select';
				$d->values = function(Product $e) {
					return ProductUi::getVat($e['structure']);
				};
				$d->required = TRUE;
				// Les prix pro saisis toutes taxes comprises se reconvertissent au taux choisi
				$d->attributes += [
					'data-price-input-rates' => fn(\util\FormUi $form, Product $e) => $e->isProPriceIncluding() ? json_encode(ProductSetting::getVatRates($e['structure'])) : NULL
				];
				break;

			case 'proAccountNumber':
			case 'privateAccountNumber':
				\Asset::css('preaccounting', 'preaccounting.css');

				$d->autocompleteDefault = function(Product $e) use($property) {

					if($e[$property] === NULL) {
						return NULL;
					}

					$accountProperty = mb_substr($property, 0, mb_strlen($property) - mb_strlen('Number'));
					if(isset($e[$accountProperty]) === FALSE or $e[$accountProperty]->empty()) {
						return NULL;
					}

					return $e[$accountProperty];

				};
				$d->wrapper = $property;

				$body = [
					'classPrefix' => \account\AccountSetting::PRODUCT_ACCOUNT_CLASS,
				];
				
				if(get_exists($property.'Number') and GET($property.'Number') === '0') {
					$body['noAccount'] = TRUE;
				}
				$body['strictOrPrefix'] = TRUE;
				$body['breakdown'] = \account\SaleBreakdownLib::SEARCH_SALE;
				$d->autocompleteBody = $body;
				$d->attributes['data-account-breakdown'] = $property;
				$d->after = fn(\util\FormUi $form, Product $e) => \util\FormUi::info(
					'<div class="color-warning">'.
							s("Vous n'avez pas choisi un compte de produit (classe <b>{value}</b>). Vérifiez votre saisie.", \account\AccountSetting::PRODUCT_ACCOUNT_CLASS).
						'</div>',
					'hide', 'hint-'.$property,
				).(in_array($property, $e['propertiesBreakdown'] ?? []) ? \util\FormUi::info(
					'<div class="color-warning">'.s("Choisissez un compte de 7011 à 7014 ou une de leurs subdivisions, conformément au plan comptable agricole.").'</div>',
					'account-breakdown-hint',
				) : '');
				
				new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));

				break;

		}

		return $d;

	}

}
?>
