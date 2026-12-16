<?php
/**
 * Les gestes d'une ligne de l'écran de vérification : l'ajouter (« Ajouter un article », R-08), la
 * corriger (c2, R-33), en saisir la seule TVA sur une feuille importée par adhérent, la supprimer quand la
 * lecture l'a vue en trop, l'associer à un produit ou en faire un article sans produit (F1, R-15), créer son
 * produit (c1, R-17). Tous rechargent la fiche du ticket, qui recalcule les groupes, les écarts et le cadenas.
 */
$updateSale = function(\stdClass $data, string $property): void {

	$eLineBefore = clone $data->e;

	$fw = new FailWatch();

	$data->e->build([$property], $_POST, new \PropertyList('update'));

	$fw->validate();

	$eDocument = $data->e['document'];
	$eDocument['customer'] = \selling\CustomerLib::getById($eDocument['customer'])->validate();

	$suggestions = \external\MappingLib::getSuggestions($data->eStructure, new Collection([$data->e['id'] => $data->e]));

	\external\LineLib::updateSale($data->e, $suggestions[$data->e['position']] ?? new \product\Product());

	\external\DocumentLib::fillRead($eDocument, $data->eStructure, \external\LineLib::getByDocument($eDocument));

	$data->discountChanged = \external\ImportLib::isDiscountChanged($data->eStructure, $eDocument, $eLineBefore);

	throw new ViewAction($data);

};

new \external\LinePage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canSelling');

	// Une structure sans l'offre lit l'écran fermé de l'abonnement, comme sur la fiche du document (`document.p.php`)
	\structure\StructureLib::validateSoftware($data, 'external');

	$data->eStructure->validate(fn(\structure\Structure $eStructure) => \external\ExternalSetting::acceptStructure($eStructure));

})
	->getCreateElement(function($data) {

		$eDocument = \external\DocumentLib::getById(INPUT('document'))->validate();

		\external\SheetLib::fillMode($eDocument);

		return \external\LineLib::getCreateElement($eDocument);

	})
	// Le produit avec la sélection des résultats de recherche : le champ d'association l'affiche comme
	// l'un d'eux, vignette et détails compris.
	->getElement(fn($data) => \external\LineLib::getById(INPUT('id'), \external\Line::getSelection() + [
		'unit' => \external\LineLib::UNIT_SELECTION,
		'product' => \product\Product::getSelection()
	]))
	->applyElement(function($data, \external\Line $eLine) {

		$eLine['document'] = \external\DocumentLib::getById($eLine['document']);

		\external\SheetLib::fillMode($eLine['document']);

	})
	->create(function($data) {

		$data->e['cUnit'] = \product\UnitLib::getByStructure($data->eStructure);

		// « Ajouter un article de … » sous l'écart au total : l'écart se recalcule ici, il ne voyage pas
		$data->e['remainder'] = GET('remainder', 'bool');

		if($data->e['remainder']) {
			\external\LineLib::fillRemainder($data->e);
		}

		throw new ViewAction($data);

	})
	->doCreate(fn() => throw new ReloadAction())
	->update(function($data) {

		$data->e['cUnit'] = \product\UnitLib::getByStructure($data->eStructure);

		// La TVA que le contrôle compte, que `LineLib::update()` retrouve si elle revient telle quelle
		$eLineControlled = \external\LineLib::getControlled($data->eStructure, $data->e['document'], $data->e);

		$data->e['vatAmount'] = $eLineControlled['vatAmount'];
		$data->e['rateProduct'] = $eLineControlled['rateProduct'];

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate', 'acceptUpdateLine'])
	->doUpdate(fn() => throw new ReloadAction(), validate: ['canUpdate', 'acceptUpdate', 'acceptUpdateLine'])
	->read('updateVat', function($data) {

		// La feuille n'imprime aucune TVA : vide, le champ la laisse à saisir, et 0 dit qu'il n'y en a pas
		if(\external\DocumentLib::isVatUnprinted($data->e)) {
			$data->e['vatAmount'] = NULL;
		}

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdateVat'])
	->write('doUpdateVat', function($data) {

		$fw = new FailWatch();

		$data->e->build(\external\LineLib::getPropertiesUpdate('vat'), $_POST, new \PropertyList('update'));

		$fw->validate();

		\external\LineLib::updateVat($data->e);

		throw new ReloadAction();

	}, validate: ['canUpdate', 'acceptUpdateVat'])
	->doDelete(fn() => throw new ReloadAction('external', 'Line::deleted'))
	/**
	 * Le produit choisi ou « sans produit » : `free` dit lequel, et seule la propriété du geste se
	 * construit, l'autre étant effacée par `associate()`.
	 */
	->write('doAssociate', function($data) {

		$origin = POST('free', 'bool') ? 'free' : 'product';

		$fw = new FailWatch();

		$data->e->build(\external\LineLib::getPropertiesUpdate($origin), $_POST, new \PropertyList('update'));

		$fw->validate();

		\external\LineLib::associate($data->e, $origin);

		throw new ReloadAction();

	}, validate: ['canUpdate', 'acceptUpdate'])
	->write('doUpdatePrice', fn($data) => $updateSale($data, 'unitPrice'), validate: ['canUpdate', 'acceptUpdateSale'])
	->write('doUpdateQuantity', fn($data) => $updateSale($data, 'quantitySale'), validate: ['canUpdate', 'acceptUpdateSale'])
	// La recherche du champ produit de la ligne : elle n'écrit rien, mais ne sert que le formulaire
	// d'association, et se garde comme lui
	->read('query', function($data) {

		$data->cProduct = \external\MappingLib::getFromQuery($data->eStructure, $data->e, POST('query'));

		throw new ViewAction($data);

	}, 'post', validate: ['canUpdate', 'acceptUpdate'])
	/**
	 * c1 reprend la préparation de `product:create` (`product/page/product.p.php`) : le profil se
	 * choisit comme pour toute création, puis le produit se pré-remplit depuis la ligne.
	 */
	->read('createProduct', function($data) {

		$data->eStructure->validateVerified();

		$eProduct = new \product\Product([
			'structure' => $data->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => new \product\Product(),
			'cCategory' => \product\CategoryLib::getByStructure($data->eStructure),
			'cUnit' => \product\UnitLib::getByStructure($data->eStructure),
			'cProductVariant' => new Collection(),
			'duplicateOf' => new \product\Product(),
			'profile' => \product\Product::GET('profile', 'profile'),
			'organic' => $data->eStructure['organic'],
			'qualities' => $data->eStructure['qualities'],
			'vat' => $data->eStructure->conf(\selling\Configuration::class)['defaultVat'],
			'private' => TRUE,
			'pro' => TRUE,
		]);

		$eProduct->validate('canCreate', 'acceptCreate');

		\external\LineLib::prepareProduct($data->e, $eProduct);

		$data->eProduct = $eProduct;

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate'])
	->write('doCreateProduct', function($data) {

		$data->eStructure->validateVerified();

		$eProduct = new \product\Product([
			'structure' => $data->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => new \product\Product()
		]);

		$eProduct->validate('canCreate', 'acceptCreate');

		$fw = new FailWatch();

		$eProduct->build(\product\ProductLib::getPropertiesCreate()($eProduct), $_POST, new \PropertyList('create'));

		$fw->validate();

		\external\LineLib::createProduct($data->e, $eProduct);

		throw new ReloadAction();

	}, validate: ['canUpdate', 'acceptUpdate']);
?>
