<?php
namespace selling;

class GridUi {

	public function __construct() {

		\Asset::css('selling', 'customer.css');
		\Asset::js('selling', 'grid.js');

	}

	public function create(Grid $e): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/grid:doCreate', ['id' => 'grid-create']);

			$h .= $form->hidden('structure', $e['structure']['id']);

			if($e['product']->notEmpty()) {
				$h .= $form->hidden('product', $e['product']['id']);
				$product = \product\ProductUi::getVignette($e['product'], '2rem').'  '.encode($e['product']['name']);
			} else {
				$product = $form->dynamicField($e, 'product');
			}

			$h .= $form->group(
				self::p('product')->label,
				$product
			);

			if($e['customer']->notEmpty()) {

				$h .= $form->hidden('customer', $e['customer']['id']);

				$h .= $form->group(
					self::p('customer')->label,
					'<b>'.encode($e['customer']->getName()).'</b>  (<a href="'.\util\HttpUi::removeArgument(LIME_REQUEST, 'customer').'">'.s("changer").'</a>)'
				);
			} else if($e['group']->notEmpty()) {

				$h .= $form->hidden('group', $e['group']['id']);

				$h .= $form->group(
					self::p('group')->label,
					'<span class="badge" style="'.\util\ColorUi::getBadgeStyle($e['group']['color']).'">'.encode($e['group']['name']).'</span>  (<a href="'.\util\HttpUi::removeArgument(LIME_REQUEST, 'group').'">'.s("changer").'</a>)'
				);
			} else {

				$h .= $form->group(
					s("Pour"),
					'<div class="mb-1">'.$form->dynamicField($e, 'customer').'</div>'.
					'<div>'.$form->dynamicField($e, 'group').'</div>'
				);

			}

			if(
				$e['product']->notEmpty() and
				($e['customer']->notEmpty() or $e['group']->notEmpty())
			) {

				$h .= $form->dynamicGroup($e, 'price');
				$h .= self::getPriceDiscountGroup($form, $e);
				$h .= self::getPriceStepsGroup($form, $e);

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-grid-create',
			title: s("Ajouter un prix"),
			body: $h
		);

	}

	public function getGridByProduct(\product\Product $eProduct, \Collection $cGrid, \Collection $cProductVariant = new \Collection(), bool $title = TRUE): string {

		if($eProduct->isManipulable() === FALSE) {
			return '';
		}

		// Sur la fiche d'un principal, la liste couvre toute la famille : un prix
		// personnalisé se pose sur une ligne précise, la colonne Variante la nomme.
		$withVariant = $cProductVariant->notEmpty();

		// En prix par variante, le geste descend sur le menu de chaque variante
		// (VariantUi::getVariantMenu(), retour du 2026-09-04) : la section n'a plus
		// d'entrée pour le créer, elle ne fait plus que lister ce qui existe déjà.
		$isVariantPriced = ($withVariant and $eProduct['priceMode'] === \product\Product::VARIANT);

		// En prix commun, $cGrid est déjà repliée une ligne par destinataire
		// (VariantLib::applySharedGridDisplay(), préparé en page) : la colonne Variante n'a
		// alors plus de ligne précise à nommer, elle nomme la famille (décidé le 2026-09-04).
		$isSharedPriced = ($withVariant and $eProduct['priceMode'] === \product\Product::SHARED);

		$createUrl = NULL;

		if($isVariantPriced === FALSE) {

			if($withVariant) {

				// En prix commun, un prix personnalisé posé sur une variante s'écrit sur
				// toute la famille (GridLib::synchronizeFamily()) : la ligne choisie ici
				// n'a donc pas besoin d'être précisément celle que le client achètera,
				// il faut seulement qu'elle soit vendable — le premier statut Grid::product.check
				// accepte (relecteur du 2026-09-02, n° 5).
				$eProductVariantActive = $cProductVariant->find(fn(\product\Product $e) => $e['status'] === \product\Product::ACTIVE, limit: 1);
				$eProductForGrid = $eProductVariantActive->notEmpty() ? $eProductVariantActive : $cProductVariant->first();

			} else {
				$eProductForGrid = $eProduct;
			}

			$createUrl = '/selling/grid:create?structure='.$eProduct['structure']['id'].'&product='.$eProductForGrid['id'];

		}

		// Sans titre, quand l'onglet qui porte la grille la nomme déjà, ses gestes gardent le bord droit, où ils se
		// tenaient à côté du titre.
		$h = \main\DesignUi::getTitle(
			$title ? 'h3' : NULL,
			$title ? s("Prix personnalisés par client") : '',
			'<div>'.
				($cGrid->notEmpty() ?
					($createUrl !== NULL ? '<a href="'.$createUrl.'" class="btn btn-outline-primary">'.s("Ajouter un prix").'</a> ' : '').
					($withVariant === FALSE ? '<a data-ajax="/selling/grid:doDeleteByProduct" post-id="'.$eProduct['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Confirmer la suppression de tous les prix personnalisés ?").'">'.s("Tout supprimer").'</a> ' : '') :
					'').
				\learning\HelpUi::getButton(\learning\HelpUi::url('gestion-prix')).
			'</div>',
			attributes: $title ? [] : ['style' => '--heading-justify: flex-end']
		);

		// La rangée de l'aide reste affichée même sans prix (retour du 2026-09-04) : c'est le
		// bloc ci-dessous qui porte le geste, sans quoi « Ajouter un prix » s'y lirait deux fois.
		if($cGrid->empty()) {

			if($isVariantPriced) {
				$h .= \main\DesignUi::getBlockEmpty(s("Aucun prix personnalisé pour ce produit"), s("Ajoutez un prix personnalisé depuis le menu d'une variante."));
			} else {
				$h .= \main\DesignUi::getBlockEmpty(
					s("Aucun prix personnalisé pour ce produit"),
					s("Proposez un prix différent à un client ou à un groupe de clients pour ce produit."),
					'<a href="'.$createUrl.'" class="btn btn-primary">'.s("Ajouter un prix").'</a>'
				);
			}

			return $h;

		}

		// Au téléphone, chaque prix est une carte : le client en tête, sa catégorie sur sa rangée, la variante, le prix et la date
		// sous leurs libellés. La corbeille du bureau y passe au plateau que découvre le glissé de la carte.
		$h .= '<table class="customer-price util-table-stack util-list-cards util-table-stack-equal">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th colspan="2">'.s("Clients").'</th>';
					if($withVariant) {
						$h .= '<th>'.s("Variante").'</th>';
					}
					$h .= '<th>'.s("Prix").'</th>';
					$h .= '<th>'.s("Depuis le").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				foreach($cGrid as $eGrid) {

					// Pas de changement par rapport aux prix de base
					if($eGrid['price'] === NULL) {
						continue;
					}

					$taxes = self::getTaxes($eGrid);
					$unit = \product\UnitUi::getBy($eGrid['product']['unit'], short: TRUE);

					$h .= '<tr>';

						$h .= '<td class="td-min-content util-list-subject">';
							if($eGrid['customer']->notEmpty()) {
								$h .= CustomerUi::link($eGrid['customer']);
							} else if($eGrid['group']->notEmpty()) {
								$h .= CustomerGroupUi::link($eGrid['group']);
							}
						$h .= '</td>';

						$h .= '<td class="font-sm util-table-stack-block">';
							if($eGrid['customer']->notEmpty()) {
								$h .= CustomerUi::getCategory($eGrid['customer']);
							} else if($eGrid['group']->notEmpty()) {
								$h .= CustomerUi::getType($eGrid['group']);
							}
						$h .= '</td>';

						if($withVariant) {
							$h .= '<td data-label="'.s("Variante").'">';
								$h .= $isSharedPriced ? \product\ProductUi::link($eProduct) : \product\ProductUi::link($eGrid['product']);
							$h .= '</td>';
						}

						$h .= '<td data-label="'.s("Prix").'">';
							if($eGrid['priceInitial'] !== NULL) {
								$h .= new \product\PriceUi()->priceWithoutDiscount(self::getPriceDisplayed($eGrid, $eGrid['priceInitial']), unit: ' '.$taxes.$unit);
							}
							$h .= $eGrid->quick('price', $eGrid['price'] ? self::getPriceValue($eGrid, $eGrid['price'], ' '.$taxes, $unit) : \util\TextUi::none());
							$h .= self::getPriceStepsCell($eGrid, $taxes.$unit);
						$h .= '</td>';

						$h .= '<td data-label="'.s("Depuis le").'">';
							$h .= \util\DateUi::numeric($eGrid['updatedAt'], \util\DateUi::DATE);
						$h .= '</td>';

						$delete = 'data-ajax="/selling/grid:doDelete" post-id="'.$eGrid['id'].'"';
						$confirm = 'data-confirm="'.s("Confirmer la suppression de ce prix personnalisé ?").'"';
						$h .= \main\DesignUi::getListSwipe(\main\DesignUi::getListSwipeAction('trash', s("Supprimer"), 'danger', $delete.' '.$confirm));
						$h .= '<td class="td-min-content util-table-stack-action hide-sm-down">';
							$h .= ' <a '.$delete.' class="btn btn-only-icon btn-sm btn-outline-primary" '.$confirm.'>'.\Asset::icon('trash').'</a>';
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	public function getGridByCustomer(Customer $eCustomer, \Collection $cGrid, \Collection $cGridGroup): string {

		$canCreate = (
			new Grid(['structure' => $eCustomer['structure']])->canCreate() and
			$eCustomer->assertWrite()
		);

		$create = '/selling/grid:create?structure='.$eCustomer['structure']['id'].'&customer='.$eCustomer['id'];

		// Rien à montrer : le geste se pose dans le bloc qui le motive, et non dans une barre d'actions
		// au-dessus d'un écran vide, où le lecteur doit relier deux choses que rien ne relie.
		if($cGrid->empty()) {

			$h = self::getEmptyBlock(
				s("Aucun prix personnalisé pour ce client"),
				s("Proposez un prix différent de votre prix de base à ce client, produit par produit."),
				$canCreate ? $create : NULL
			);

			return $h.$this->getGridByGroups($eCustomer, $cGrid, $cGridGroup);

		}

		$h = \main\DesignUi::getTitle(
			NULL,
			'<div>'.($cGridGroup->notEmpty() ? '<h3>'.s("Prix personnalisés pour ce client").'</h3>' : '').'</div>',
			$canCreate ?
				'<div>'.
					'<a href="'.$create.'" class="btn btn-outline-primary">'.s("Ajouter un prix").'</a> '.
					'<a data-ajax="/selling/grid:doDeleteByCustomer" post-id="'.$eCustomer['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Confirmer la suppression de l'ensemble des prix personnalisés pour ce client ?").'">'.s("Tout supprimer").'</a> '.
					\learning\HelpUi::getButton(\learning\HelpUi::url('gestion-prix')).
				'</div>' :
				''
		);

		$h .= $this->getGridWithProduct($eCustomer, $cGrid);
		$h .= $this->getGridByGroups($eCustomer, $cGrid, $cGridGroup);

		return $h;

	}

	public function getGridByGroups(Customer $eCustomer, \Collection $cCustomerGroup, \Collection $cGridGroup): string {

		if($cGridGroup->empty()) {
			return '';
		}

		$h = '<h3>'.s("Autres prix personnalisés applicables à ce client").'</h3>';

		$h .= \main\DesignUi::getCallout('info', p("Ce client appartient à un groupe qui lui permet de bénéficier d'autres prix personnalisés par rapport aux prix de base.", "Ce client appartient à des groupes qui lui permettent de bénéficier d'autres prix personnalisés par rapport aux prix de base.", count($eCustomer['groups'])));

		$h .= $this->getGridWithProduct($eCustomer, $cGridGroup, exclude: $cCustomerGroup->getColumnCollection('product')->getIds(), hide: ['actions'], show: ['group']);

		return $h;

	}

	public function getGridByGroup(CustomerGroup $eCustomerGroup, \Collection $cGrid): string {

		$canCreate = new Grid(['structure' => $eCustomerGroup['structure']])->canCreate();
		$create = '/selling/grid:create?structure='.$eCustomerGroup['structure']['id'].'&group='.$eCustomerGroup['id'];

		if($cGrid->empty()) {

			return self::getEmptyBlock(
				s("Aucun prix personnalisé pour ce groupe"),
				s("Proposez un prix différent de votre prix de base aux clients de ce groupe, produit par produit."),
				$canCreate ? $create : NULL
			);

		}

		$h = \main\DesignUi::getTitle(
			NULL,
			'<div></div>',
			$canCreate ?
				'<div>'.
					'<a href="'.$create.'" class="btn btn-outline-primary">'.s("Ajouter un prix").'</a> '.
					($cGrid->notEmpty() ? '<a data-ajax="/selling/grid:doDeleteByGroup" post-id="'.$eCustomerGroup['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Confirmer la suppression de l'ensemble des prix personnalisés pour ce groupe ?").'">'.s("Tout supprimer").'</a> ' : '').
					\learning\HelpUi::getButton(\learning\HelpUi::url('gestion-prix')).
				'</div>' :
				''
		);

		$h .= $this->getGridWithProduct($eCustomerGroup, $cGrid);

		return $h;

	}

	public function getGridWithProduct(Customer|CustomerGroup $eSource, \Collection $cGrid, ?array $exclude = NULL, array $hide = [], array $show = []): string {

		if($cGrid->empty()) {
			return '';
		}

		// Au téléphone, chaque prix est une carte : la vignette et le produit sur la première rangée, puis le groupe sur
		// sa rangée et les prix à parts égales, leurs noms une fois en tête des cartes. La corbeille du bureau y passe
		// au plateau que découvre le glissé de la carte.
		$h = '<table class="customer-price util-table-stack util-list-cards util-table-stack-equal util-table-stack-equal-head mb-3">';

			$h .= '<thead>';
				$h .= '<tr class="util-table-stack-head util-table-stack-card-only">';
					$h .= '<th>'.s("Prix de base").'</th>';
					$h .= '<th>'.s("Prix personnalisé").'</th>';
					$h .= '<th>'.s("Depuis le").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th></th>';
					$h .= '<th>'.s("Produit").'</th>';
					if(in_array('group', $show)) {
						$h .= '<th>'.s("Groupe").'</th>';
					}
					$h .= '<th class="text-end">'.s("Prix de base").'</th>';
					$h .= '<th>'.s("Prix personnalisé").'</th>';
					$h .= '<th>'.s("Depuis le").'</th>';
					if(in_array('actions', $hide) === FALSE) {
						$h .= '<th></th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				foreach($cGrid as $eGrid) {

					// Pas de changement par rapport aux prix de base
					if($eGrid['price'] === NULL) {
						continue;
					}

					$eProduct = $eGrid['product'];

					$taxes = self::getTaxes($eGrid);
					$unit = \product\UnitUi::getBy($eProduct['unit'], short: TRUE);
					$priceSuffix = $taxes.$unit;

					$isExcluded = ($exclude !== NULL and in_array($eGrid['product']['id'], $exclude));

					$h .= '<tr class="util-table-stack-lead" '.($isExcluded ? 'style="opacity: 0.2"' : '').'>';

						$h .= '<td class="td-min-content">';
							$h .= \product\ProductUi::getVignette($eProduct, '3rem');
						$h .= '</td>';

						$h .= '<td>';
							$h .= '<a href="'.\product\ProductUi::url($eProduct).'" class="util-list-subject">'.encode($eProduct->getName(withPrincipal: TRUE)).'</a>';
							if($eProduct['additional']) {
								$h .= '<div><small><u>'.encode($eProduct['additional']).'</u></div>';
							}
						$h .= '</td>';

						if(in_array('group', $show)) {
							$h .= '<td class="util-table-stack-block">'.CustomerGroupUi::link($eGrid['group']).'</td>';
						}

						$h .= '<td class="text-end" data-label="'.s("Prix de base").'">';
							$defaultPrice = $eProduct[$eSource['type'].'Price'];
							if($defaultPrice !== NULL) {
								$h .= ($eSource['type'] === Customer::PRO) ? \product\ProductUi::getProPriceValue($eProduct, $defaultPrice, ' '.$taxes, $unit) : \util\TextUi::money($defaultPrice).' '.$priceSuffix;
							} else {
								$h .= \util\TextUi::none();
							}
						$h .= '</td>';

						$h .= '<td data-label="'.s("Prix personnalisé").'">';
							if($eGrid['priceInitial'] !== NULL) {
								$h .= new \product\PriceUi()->priceWithoutDiscount(self::getPriceDisplayed($eGrid, $eGrid['priceInitial']), unit: ' '.$priceSuffix);
							}
							$h .= '<b class="font-xl">'.$eGrid->quick('price', $eGrid['price'] ? self::getPriceValue($eGrid, $eGrid['price'], ' '.$taxes, $unit) : \util\TextUi::none()).'</b>';
							$h .= self::getPriceStepsCell($eGrid, $priceSuffix);
						$h .= '</td>';

						$h .= '<td data-label="'.s("Depuis le").'">';
							$h .= \util\DateUi::numeric($eGrid['updatedAt'], \util\DateUi::DATE);
						$h .= '</td>';

						if(in_array('actions', $hide) === FALSE) {
							$delete = 'data-ajax="/selling/grid:doDelete" post-id="'.$eGrid['id'].'" data-confirm="'.s("Confirmer la suppression de ce prix personnalisé ?").'"';
							$h .= \main\DesignUi::getListSwipe(\main\DesignUi::getListSwipeAction('trash', s("Supprimer"), 'danger', $delete));
							$h .= '<td class="td-min-content util-table-stack-action hide-sm-down">';
								$h .= ' <a '.$delete.' class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('trash').'</a>';
							$h .= '</td>';
						}

					$h .= '</tr>';

					if($exclude !== NULL) {
						$exclude[] = $eProduct['id'];
					}

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * L'écran qui n'a rien à montrer : le titre, la phrase et le geste dans le même bloc.
	 *
	 * Un bloc vide plutôt qu'une phrase seule avec des boutons flottant à droite : un bouton
	 * posé loin du texte qui le motive laisse au lecteur le soin de relier deux choses que rien ne
	 * relie (page du design system).
	 */
	public static function getEmptyBlock(string $titre, string $phrase, ?string $create): string {

		$buttons = '';
		if($create !== NULL) {
			$buttons .= '<a href="'.$create.'" class="btn btn-primary">'.s("Ajouter un prix").'</a>';
		}
		$buttons .= \learning\HelpUi::getButton(\learning\HelpUi::url('gestion-prix'));

		return \main\DesignUi::getBlockEmpty($titre, $phrase, $buttons);

	}

	/**
	 * Le groupe du prix remisé, replié derrière le bouton « Prix remisé ».
	 *
	 * Même forme que sur la fiche du produit et sur le panneau de l'offre : un groupe avec son
	 * libellé à gauche, et non un champ collé sous le prix de base.
	 */
	public static function getPriceDiscountGroup(\util\FormUi $form, Grid $e): string {

		$eProduct = $e['product'];
		$unit = \product\UnitUi::getSingular($eProduct['unit'], short: TRUE);
		$taxes = $e->isPriceIncluding() ? s("TTC") : CustomerUi::getTaxes($e['customer']->notEmpty() ? $e['customer']['type'] : Customer::PRIVATE);

		// Au pas du prix : un prix remisé saisi toutes taxes comprises s'enregistre hors taxes à 4 décimales
		return $form->group(
			self::p('priceDiscount')->label,
			self::getPriceInput($form, $e, 'priceDiscount', ($e['priceInitial'] ?? NULL) !== NULL ? $e['price'] : NULL, ['step' => 0.0001],
				$form->unit('€ '.$taxes.' / '.$unit)
				.$form->addon(new \product\PriceUi()->getDiscountTrashAddon('grid'))
			),
			[
				'data-wrapper' => 'priceDiscount',
				'data-price-discount' => 'field',
				'data-price-discount-reference' => 'grid',
				'class' => ($e['priceInitial'] ?? NULL) !== NULL ? '' : 'hide'
			]
		);

	}

	/**
	 * Le groupe des paliers du prix personnalisé, replié derrière le bouton « Remise sur volume ».
	 *
	 * Même composant et même geste que la fiche produit et que le panneau de l'offre : trois écrans
	 * qui règlent la même chose ne doivent pas se régler de trois façons.
	 */
	public static function getPriceStepsGroup(\util\FormUi $form, Grid $e): string {

		$eProduct = $e['product'];
		$unit = \product\UnitUi::getSingular($eProduct['unit'], short: TRUE);
		$taxes = $e->isPriceIncluding() ? s("TTC") : CustomerUi::getTaxes($e['customer']->notEmpty() ? $e['customer']['type'] : Customer::PRIVATE);

		return $form->group(
			s("Remise sur volume"),
			\product\ProductUi::getPriceStepsTable($form, 'priceSteps', $e['priceSteps'], 'price', 'priceDiscount', $unit, '€ '.$taxes.' / '.$unit, $e->isPriceIncluding() ? $eProduct->getVatRate() : NULL),
			[
				'data-wrapper' => 'priceSteps',
				'data-price-steps' => 'field',
				'data-price-steps-reference' => 'grid-steps',
				'class' => $e['priceSteps'] ? '' : 'hide'
			]
		);

	}

	/**
	 * La base d'un prix personnalisé à l'écran, rien pour une structure sans TVA.
	 */
	public static function getTaxes(Grid $eGrid): string {

		if($eGrid['structure']->conf()['hasVat'] === FALSE) {
			return '';
		} else if($eGrid->isPriceIncluding()) {
			return s("TTC");
		} else {
			return CustomerUi::getTaxes($eGrid->getType());
		}

	}

	/**
	 * Un prix personnalisé enregistré, dans la base où il se saisit.
	 */
	public static function getPriceDisplayed(Grid $eGrid, float $price): float {
		return $eGrid->isPriceIncluding() ? $eGrid['product']->calcPriceIncludingVat($price) : $price;
	}

	/**
	 * Un prix personnalisé dans une liste, suivi de sa base et de son unité. Saisi toutes taxes comprises, il
	 * porte dessous le prix hors taxes enregistré, comme les prix pro du produit.
	 */
	public static function getPriceValue(Grid $eGrid, float $price, string $taxes, string $unit): string {

		if($eGrid->isPriceIncluding()) {
			return \product\ProductUi::getProPriceValue($eGrid['product'], $price, $taxes, $unit);
		} else {
			return \util\TextUi::money($price).$taxes.$unit;
		}

	}

	/**
	 * Le champ d'un prix personnalisé, dans la base où la structure saisit ses prix pro quand il est
	 * professionnel, au taux du produit.
	 */
	public static function getPriceInput(\util\FormUi $form, Grid $e, string $name, ?float $price, array $attributes, string $addons): string {

		return new \product\PriceUi()->getInput($form, $name, $price, $e->isPriceIncluding() ? $e['product']->getVatRate() : NULL, ($name === 'price') ? 'priceInput' : NULL, $attributes, $addons);

	}

	/**
	 * Ce que la ligne d'un prix personnalisé dit de son barème, ou rien.
	 *
	 * ⚠️ Les paliers **qui s'appliquent**, pas ceux qui sont écrits : le prix personnalisé peut avoir
	 * baissé sous un palier posé plus tôt, et l'annoncer promettrait un tarif que le client
	 * n'obtiendra jamais.
	 */
	public static function getPriceStepsCell(Grid $eGrid, string $suffix): string {

		$steps = $eGrid->getEffectivePriceSteps();

		if($steps === []) {
			return '';
		}

		$h = '';

		foreach($steps as $step) {
			$h .= '<div class="util-annotation">'.s("{price} à partir de {from}", [
				'price' => \util\TextUi::money(self::getPriceDisplayed($eGrid, $step['price'])).' '.$suffix,
				'from' => \product\UnitUi::getValue($step['from'], $eGrid['product']['unit'], TRUE)
			]).'</div>';
		}

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Grid::model()->describer($property, [
			'product' => s("Produit"),
			'group' => s("Clients"),
			'customer' => s("Client"),
			'price' => s("Prix"),
			'priceDiscount' => s("Prix remisé"),
		]);

		switch($property) {

			case 'product' :
				$d->attributes['id'] = 'grid-write-product';
				$d->autocompleteDispatch = '#grid-write-product';
				$d->autocompleteBody = function(\util\FormUi $form, Grid $e) {

					$e->expects([
						'structure',
						'customer',
						'group'
					]);

					return [
						'structure' => $e['structure']['id'],
						'type' => $e['customer']['type'] ?? $e['group']['type'] ?? NULL
					];

				};
				new \product\ProductUi()->query($d);
				break;

			case 'customer':
				$d->attributes['id'] = 'grid-write-customer';
				$d->autocompleteDispatch = '#grid-write-customer';
				$d->autocompleteBody = function(\util\FormUi $form, Grid $e) {
					return [
						'structure' => $e['structure']['id'],
					];
				};
				new \selling\CustomerUi()->query($d);
				$d->prepend = s("Un client");
				break;

			case 'group':
				$d->values = fn(Grid $e) => $e['cCustomerGroup'] ?? $e->expects(['cCustomerGroup']);
				$d->prepend = s("Un groupe de clients");
				$d->attributes = [
					'onchange' => 'Grid.changeGroup(this);'
				];
				break;

			case 'price':
				$d->field = function(\util\FormUi $form, Grid $e) {

					$unit = s("€ {taxes}", ['taxes' => GridUi::getTaxes($e).\product\UnitUi::getBy($e['product']['unit'], short: TRUE)]);

					$price = ($e['priceInitial'] ?? NULL) !== NULL ? $e['priceInitial'] : $e['price'] ?? NULL;

					// un prix remisé à 0 € reste une remise à afficher
					$hasDiscountPrice = (($e['priceInitial'] ?? NULL) !== NULL and ($e['price'] ?? NULL) !== NULL);

					$h = GridUi::getPriceInput($form, $e, 'price', $price, [
						'step' => 0.0001,
						'onrender' => 'this.focus();',
						'onfocus' => 'this.select()'
					], $form->unit($unit));
					// Les deux boutons partagent le même `field-action`, comme sur la fiche produit et
					// sur le panneau de l'offre : trois écrans qui règlent la même chose ne doivent pas
					// se régler de trois façons.
					// Les paliers se règlent dans le panneau, que le quick ne remplace pas : il ne
					// construit pas `priceSteps` et son bouton n'ouvrirait donc rien.
					$h .= \util\FormUi::getFieldAction(
						new \product\PriceUi()->getDiscountLink('grid', hasDiscountPrice: $hasDiscountPrice)
						.($e->isQuick() ? '' : \product\ProductUi::getPriceStepsLink('grid-steps', (bool)$e['priceSteps']))
					);

					// Le quick ne rend que la propriété qu'on lui demande, mais il construit aussi
					// `priceDiscount` : sans son champ, le bouton « Remiser » n'ouvre rien et le prix
					// remisé arrive vide à `build()`, qui le lit comme une remise à 0 €.
					if($e->isQuick()) {
						$h .= GridUi::getPriceDiscountGroup($form, $e);
					}

					return $h;

				};
				break;
		}

		return $d;

	}

}
?>
