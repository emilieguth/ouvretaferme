<?php
/**
 * Banc de contrôle des thèmes de boutique.
 *
 * Il vit sur le domaine des boutiques, et non sur celui de l'application :
 * l'audit charge les pages à mesurer dans des cadres et lit leur contenu, ce
 * qu'une origine différente interdirait.
 */
new Page(function($data) {

		\shop\ShopLib::validateHost(new \shop\Shop());

		if(\user\ConnectionLib::isSuper() === FALSE) {
			throw new RedirectAction(\Lime::getUrl());
		}

	})
	// Le domaine des boutiques préfixe les chemins par shop/public : c'est là que
	// la route doit se déclarer pour être atteignable depuis lui. La priorité la
	// place avant le motif {fqn}, qui capterait sinon « audit » comme une
	// boutique.
	->get([[
		'/shop/public/audit',
		'@priority' => 1
	]], function($data) {

		// La boutique auditée doit avoir des produits en vente : une vente fermée
		// n'affiche aucune carte et l'audit ne mesurerait rien.
		$data->cShop = \shop\Shop::model()
			->select(['id', 'name', 'fqn', 'customDisplay', 'productInput'])
			->whereStatus(\shop\Shop::OPEN)
			->sort(['name' => SORT_ASC])
			->getCollection();

		$data->fqn = GET('boutique', 'string', $data->cShop->first()['fqn'] ?? '');

		$data->cDesign = \shop\DesignLib::getAll();

		throw new ViewAction($data);

	});
?>
