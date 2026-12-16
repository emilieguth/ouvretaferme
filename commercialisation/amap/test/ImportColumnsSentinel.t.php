<?php
namespace amap;

/**
 * La documentation de l'import d'adhérents dit-elle encore ce que l'import accepte ?
 *
 * L'aide de l'import d'adhérents et l'exemple `amap/static/adherents.csv` ne présentent
 * qu'un sous-ensemble des colonnes du tableur de clients, celles qui ont un sens pour un adhérent.
 * Le reste du format vit dans `selling`, et celui qui y ajoutera une colonne travaillera dans un
 * autre package, sans raison d'ouvrir la doc : la doc a déjà menti une fois pour cette raison, en
 * annonçant des colonnes professionnelles obligatoires à un collectif qui n'en a aucune.
 *
 * Elle compare dans les deux sens : la colonne apparue que personne n'a rangée, et la déclaration
 * devenue fausse parce que la colonne a disparu.
 *
 * ⚠️ Ce que cette sentinelle ne dit pas : l'import ne refuse aucune colonne à une AMAP.
 * `CsvLib::convertCustomers()` ne connaît pas la structure, un tableur d'AMAP qui porte les vingt-
 * deux colonnes passe. Le sous-ensemble est ce qui est présenté, pas ce qui est accepté.
 *
 * Lancement : dev/test package=amap file=ImportColumnsSentinel
 */
class ImportColumnsSentinelTest extends \Test {

	/**
	 * Les colonnes du tableur de clients que la doc d'une AMAP ne présente pas, avec la raison.
	 * Une colonne ajoutée à `CsvLib::IMPORT_CUSTOMER_COLUMNS` échoue ici tant qu'elle n'est ni
	 * présentée à l'AMAP ni écartée d'une ligne.
	 */
	const EXCLUDED = [
		'type' => 'un adhérent est un particulier, CsvLib::getCustomers() pose la valeur quand la colonne manque et écarte la ligne d\'un professionnel (proExcluded)',
		'pro_commercial_name' => 'professionnel, refusé sur un particulier (commercialNameIncompatible)',
		'pro_legal_name' => 'professionnel, refusé sur un particulier (legalNameIncompatible)',
		'pro_contact_name' => 'professionnel',
		'pro_siret' => 'professionnel',
		'pro_vat_number' => 'professionnel',
		'groups' => 'une AMAP n\'a aucun écran de groupes de clients, la gestion vit sous settings-commercialisation ; CsvLib::getCustomers() ignore la colonne (groupsIgnored)',
		'delivery_street_1' => 'une adresse d\'adhérent n\'est ni saisie ni affichée par le produit',
		'delivery_street_2' => 'idem',
		'delivery_postcode' => 'idem',
		'delivery_city' => 'idem',
		'delivery_country' => 'CsvLib::getCustomers() reprend le pays de l\'AMAP quand les deux pays manquent',
		'invoice_street_1' => 'une adresse d\'adhérent n\'est ni saisie ni affichée par le produit',
		'invoice_street_2' => 'idem',
		'invoice_postcode' => 'idem',
		'invoice_city' => 'idem',
		'invoice_country' => 'CsvLib::getCustomers() reprend le pays de l\'AMAP quand les deux pays manquent',
	];

	public function testEveryColumnIsPresentedOrExcluded(): void {

		$all = \selling\CsvLib::IMPORT_CUSTOMER_COLUMNS;
		$ranked = array_merge(\selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP, array_keys(self::EXCLUDED));

		$missing = array_diff($all, $ranked);
		$stale = array_diff($ranked, $all);
		$both = array_intersect(\selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP, array_keys(self::EXCLUDED));

		$this->assertEquals([], array_values($missing), 'colonnes de CsvLib::IMPORT_CUSTOMER_COLUMNS ni présentées à l\'AMAP ni déclarées dans EXCLUDED : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'colonnes déclarées qui ne sont plus dans CsvLib::IMPORT_CUSTOMER_COLUMNS : '.implode(', ', $stale));
		$this->assertEquals([], array_values($both), 'colonnes à la fois présentées à l\'AMAP et déclarées écartées : '.implode(', ', $both));

	}

	/**
	 * L'ordre du sous-ensemble suit celui du format, pour que la doc et l'exemple se lisent dans
	 * l'ordre des colonnes du tableur.
	 */
	public function testPresentedColumnsFollowTheFormatOrder(): void {

		$expected = array_values(array_intersect(\selling\CsvLib::IMPORT_CUSTOMER_COLUMNS, \selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP));

		$this->assertEquals($expected, \selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP, 'CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP ne suit pas l\'ordre du format : attendu '.implode(', ', $expected));

	}

	public function testExampleFileMatchesPresentedColumns(): void {

		$path = \dev\SentinelLib::getRoot().'/commercialisation/amap/static/adherents.csv';

		// `assertTrue()` enregistre l'échec et rend un booléen, il n'interrompt pas la méthode : sans
		// cette garde, `fopen()` rend FALSE et `fgetcsv()` lève, ce qui coupe le fichier de test entier
		// au lieu de nommer le cas que cette sentinelle existe pour attraper.
		if($this->assertTrue(is_file($path), 'l\'exemple CSV de la doc est introuvable : '.$path) === FALSE) {
			return;
		}

		$handle = fopen($path, 'r');
		$header = fgetcsv($handle, escape: '');
		fclose($handle);

		$this->assertEquals(\selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP, $header, 'l\'en-tête de adherents.csv ne présente pas les mêmes colonnes que la doc : '.implode(', ', $header));

	}

	/**
	 * La documentation présente les colonnes de `IMPORT_CUSTOMER_COLUMNS_AMAP` d'après
	 * `CsvUi::getImportCustomersDefinitions()`. Une colonne ajoutée à la liste sans sa description
	 * rendrait une rangée vide sur une page publique, derrière un `Undefined array key` que rien ne
	 * remonte.
	 */
	public function testEveryPresentedColumnIsDefined(): void {

		$defined = array_keys(CsvUi::getImportCustomersDefinitions());

		$missing = array_diff(\selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP, $defined);
		$stale = array_diff($defined, \selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP);

		$this->assertEquals([], array_values($missing), 'colonnes présentées à l\'AMAP sans entrée dans CsvUi::getImportCustomersDefinitions() : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'entrées de CsvUi::getImportCustomersDefinitions() que la doc ne présente plus : '.implode(', ', $stale));

	}

}
?>
