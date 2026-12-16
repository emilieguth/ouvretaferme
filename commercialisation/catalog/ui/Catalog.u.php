<?php
namespace catalog;

class CatalogUi {

	public function __construct() {

		\Asset::css('catalog', 'catalog.css');

	}

	public function getField(\util\FormUi $form, \Element $e, bool $showStructure = FALSE): string {

		$e->expects(['cCatalog']);

		$h = '<div class="field-radio-group">';

				foreach($e['cCatalog'] as $eCatalog) {

					$attributes = [
						'id' => 'checkbox-catalog-'.$eCatalog['id'],
						'checked' => in_array($eCatalog['id'], $e['catalogs'] ?? [])
					];

					$h .= '<div class="catalog-pick-item">';

						$h .= '<label class="field-checkbox-label">';
							$h .= $form->checkbox('catalogs[]', $eCatalog['id'], $attributes);
						$h .= '</label>';

						$h .= '<label class="catalog-pick-label" for="'.$attributes['id'].'">';
							if($showStructure) {
								$h .= '<div class="util-annotation">'.encode($eCatalog['structure']['name']).'</div>';
							}
							$h .= encode($eCatalog['name']).' <small>/ '.p("{value} produit", "{value} produits", $eCatalog['offers']).'</small>';
						$h .= '</label>';

					$h .= '</div>';

				}

		$h .= '</div>';

		return $h;

	}

	public function getList(\structure\Structure $eStructure, \Collection $cCatalog, array $products, Catalog $eCatalogSelected) {

		$h = $this->getCatalogs($cCatalog, $products, $eCatalogSelected);

		if($eCatalogSelected->empty()) {
			$h .= \main\DesignUi::getCallout('info', s("Sélectionnez un catalogue pour voir les produits associés !"));
			return $h;
		}

		$eCatalogSelected->expects(['cOffer', 'cCategory', 'cProductBasket']);

		[
			'cOffer' => $cOffer,
			'cCategory' => $cCategory,
		] = $eCatalogSelected;

		$hasCustomPrice = $eCatalogSelected['cOffer']->contains(fn($eOffer) => $eOffer['priceSource'] === Offer::OFFER);

		$items = '';
		if($eCatalogSelected->canUpdate()) {
			$items .= '<a href="/catalog/catalog:update?id='.$eCatalogSelected['id'].'" class="dropdown-item">'.s("Modifier le catalogue").'</a>';
		}
		$items .= '<a href="/selling/sale:createCollection?structure='.$eStructure['id'].'&catalog='.$eCatalogSelected['id'].'" class="dropdown-item">'.s("Saisir une vente depuis le catalogue").'</a>';
		// Un seul panier du type du catalogue s'ouvre sans l'étape qui choisit le panier (`BasketLib::getByCatalog()`)
		if($eCatalogSelected['cProductBasket']->notEmpty()) {
			$url = ($eCatalogSelected['cProductBasket']->count() === 1) ?
				\selling\CompositionUi::urlCreate($eCatalogSelected['cProductBasket']->first(), $eCatalogSelected) :
				\selling\CompositionUi::urlCreateByCatalog($eCatalogSelected);
			$items .= '<a href="'.$url.'" class="dropdown-item">'.s("Composer un panier").'</a>';
		}
		if($hasCustomPrice) {
			$items .= '<a data-ajax="/catalog/catalog:doSynchronizePrices" post-id="'.$eCatalogSelected['id'].'" data-confirm="'.s("Les prix différents des prix de base seront actualisés. Voulez-vous continuer ?").'" class="dropdown-item">'.s("Synchroniser les prix du catalogue<br/>avec les prix de base des produits").'</a>';
		}
		if($eCatalogSelected->acceptDuplicate()) {
			$items .= '<a href="/catalog/catalog:duplicate?id='.$eCatalogSelected['id'].'" class="dropdown-item">'.s("Dupliquer le catalogue").'</a>';
		}
		if($eCatalogSelected->canDelete()) {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
			$items .= '<a data-ajax="/catalog/catalog:doDelete" post-id="'.$eCatalogSelected['id'].'" data-confirm="'.s("Êtes-vous sûr de vouloir supprimer définitivement ce catalogue ? Vous ne pourrez plus y accéder mais il restera actif sur les ventes où il est actuellement configuré.").'" class="dropdown-item">'.s("Supprimer le catalogue").'</a>';
		}

		$h .= \main\DesignUi::getTitle(
			NULL,
			($cOffer->notEmpty() and $eCatalogSelected['availability'] === Catalog::STOCK) ?
				\main\DesignUi::getCallout('info', s("Ce catalogue est connecté au <link>stock des produits</link>.", ['link' => '<a href="'.\structure\StructureUi::urlSellingStock($eStructure).'">'])) :
				'<div></div>',
			'<div>'.
				// Un catalogue vide porte le même geste dans son état vide, en plein : la tête lui cède.
				($cOffer->notEmpty() ? '<a href="/catalog/offer:createCollection?catalog='.$eCatalogSelected['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter des produits").'</a> ' : '').
				\main\DesignUi::getGear($items, encode($eCatalogSelected['name'])).
			'</div>'
		);

		if($eCatalogSelected['comment']) {
			$h .= '<div class="util-note">';
				$h .= '<span class="util-note-pin">'.\Asset::icon('pin-angle-fill').'</span>';
				$h .= '<h4>'.s("Commentaire").'</h4>';
				$h .= encode($eCatalogSelected['comment']).' &raquo;';
			$h .= '</div>';
		}

		if($cOffer->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucun produit dans ce catalogue"),
				s("Ajoutez les produits que vous vendez avant de proposer ce catalogue à vos boutiques."),
				'<a href="/catalog/offer:createCollection?catalog='.$eCatalogSelected['id'].'" class="btn btn-primary">'.s("Ajouter des produits").'</a>'
			);

		} else {
			$h .= new OfferUi()->getUpdateCatalog($eStructure, $eCatalogSelected, $cOffer, $cCategory);
		}

		return $h;

	}

	protected function getCatalogs(\Collection $cCatalog, array $products, Catalog $eCatalogSelected): string {

		if($cCatalog->empty()) {
			return '';
		}

		$tabs = '';

		foreach($cCatalog as $eCatalog) {

			$url = \util\HttpUi::setArgument(LIME_REQUEST, 'catalog', $eCatalog['id'], FALSE);

			$tabs .= '<a href="'.$url.'" class="tab-item '.(($eCatalogSelected->notEmpty() and $eCatalogSelected->is($eCatalog)) ? 'selected' : '').'">';
				$tabs .= '<div>';
					$tabs .= '<span class="tab-item-name">'.encode($eCatalog['name']).'</span> '.\main\DesignUi::getCounter($products[$eCatalog['id']] ?? 0, 'solid');
					$tabs .= '<span class="tab-item-detail">';
						$tabs .= match($eCatalog['type']) {
							Catalog::PRIVATE => s("Particulier"),
							Catalog::PRO => s("Professionnel"),
						};
					$tabs .= '</span>';
				$tabs .= '</div>';
			$tabs .= '</a>';

		}

		return \main\DesignUi::getPageTabs($tabs, fold: TRUE);

	}

	public function getOne(Catalog $eCatalog): \Panel {

		if($eCatalog['cOffer']->empty()) {
			$h = \main\DesignUi::getBlockEmpty(s("Aucun produit dans ce catalogue"));
		} else {
			$h = new OfferUi()->getUpdateCatalog($eCatalog['structure'], $eCatalog, $eCatalog['cOffer'], $eCatalog['cCategory']);
		}

		return new \Panel(
			id: 'panel-catalog-show',
			title: encode($eCatalog['name']),
			body: $h
		);

	}

	public function create(Catalog $eCatalog): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/catalog/catalog:doCreate');

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eCatalog['structure']);
			$h .= $form->dynamicGroups($eCatalog, ['name*', 'type*', 'availability*']);
			$h .= $form->group(
				content: $form->submit(s("Créer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-catalog-create',
			title: s("Créer un nouveau catalogue"),
			body: $h
		);

	}

	public function update(Catalog $eCatalog): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/catalog/catalog:doUpdate');

			$h .= $form->hidden('id', $eCatalog['id']);
			$h .= $form->dynamicGroups($eCatalog, ['name', 'availability', 'comment']);
			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-catalog-update',
			title: s("Modifier un catalogue"),
			body: $h
		);

	}

	public function duplicate(Catalog $eCatalog): \Panel {

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eCatalog['id']);

		$name = '<b>'.encode($eCatalog['name']).'</b>';

		$h .= \main\DesignUi::getWeigh(
			'info',
			'copy',
			s("Dupliquer le catalogue {value}", $name),
			NULL,
			[
				['icon' => 'basket', 'text' => s("<b>La copie</b> reprendra la gamme de produits de {value}.", $name)],
				['icon' => 'tags', 'text' => s("<b>La copie</b> reprendra la grille tarifaire de {value}.", $name)]
			],
			[s("Le catalogue {value} ne change pas.", $name)],
			TRUE
		);

		$h .= $form->dynamicGroup(new Catalog(), 'name', function($d) {
			$d->label = s("Nom de la copie");
		});

		return new \Panel(
			id: 'panel-catalog-update',
			title: s("Dupliquer un catalogue"),
			dialogOpen: $form->openAjax('/catalog/catalog:doDuplicate', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Dupliquer"))
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Catalog::model()->describer($property, [
			'type' => s("Grille tarifaire"),
			'name' => s("Nom du catalogue"),
			'comment' => s("Observations"),
			'availability' => s("Gestion du stock"),
		]);

		switch($property) {

			case 'type' :
				$d->values = function(Catalog $e) {

					return $e['structure']->conf()['hasVat'] ?
						[
							\shop\Shop::PRIVATE => s("Utiliser les prix particuliers").' <span class="util-annotation">'.s("/ affichage TTC sur le catalogue").'</span>',
							\shop\Shop::PRO => s("Utiliser les prix professionnels").' <span class="util-annotation">'.s("/ affichage HT sur le catalogue").'</span>',
						] :
						[
							\shop\Shop::PRIVATE => s("Utiliser les prix particuliers"),
							\shop\Shop::PRO => s("Utiliser les prix professionnels"),
						];

				};
				break;

			case 'availability' :
				$d->values = fn(Catalog $e) => [
					Catalog::STOCK => s("Partagé").'<br/><span class="util-annotation">'.s("Le catalogue sera connecté au <link>stock des produits</link>, et le stock affiché aux clients sera donc identique pour tous les catalogues configurés de cette manière.", ['link' => '<a href="'.\structure\StructureUi::urlSellingStock($e['structure']).'">']).'</span>',
					Catalog::CUSTOM => s("Personnalisé pour ce catalogue").'<br/><span class="util-annotation">'.s("Le stock défini pour chaque produit dans ce catalogue ne sera valable que pour ce catalogue.").'</span>',
				];
				break;

			case 'productsList' :
				$d->field = function(\util\FormUi $form, Catalog $e) {
					return new \selling\ItemUi()->getCreateByProductField(
						'catalog',
						$e['cProduct'], $e['cCategory'], new \Collection(),
						fn($cProduct) => OfferUi::getCreateByCategory($form, $e['structure'], $e, $e['type'], $cProduct)
					);
				};
				break;

		}

		return $d;

	}


}
?>
