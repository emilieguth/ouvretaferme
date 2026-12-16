<?php
namespace main;

/**
 * La modification rapide dans la feuille (`QuickSheetUi::resolve()`, que `FormUi::quick()` demande par le crochet du
 * cadriciel) : la tête nomme ce qu'on modifie par `quickTitle`, encodé, ou par le libellé, qui sert alors de libellé au
 * champ, comme la tête que `quickTitleIsLabel` marque ; la feuille poste à `doQuick` ce que la bulle postait. Toute
 * propriété s'y ouvre, sauf celle que son describer exclut (`$d->quickSheet = FALSE`), qui garde la bulle.
 */
class QuickSheetFieldTest extends \Test {

	/**
	 * Le test fige ici, au 2026-12-10, les 89 couples de la liste que le produit tenait pour passer de la bulle à la
	 * feuille, hors des packages fermés que le code publié ne nomme pas, et lit la tête de chacun. C'est un échantillon
	 * que rien ne tient à jour, et une modification rapide neuve n'y entre pas.
	 */
	const PROPERTIES = [
		[\account\Account::class, 'description'],
		[\account\Account::class, 'journalCode'],
		[\account\Account::class, 'vatRate'],
		[\asset\Asset::class, 'acquisitionVat'],
		[\asset\Asset::class, 'description'],
		[\asset\Expense::class, 'amount'],
		[\catalog\Offer::class, 'available'],
		[\catalog\Offer::class, 'packaging'],
		[\catalog\Offer::class, 'price'],
		[\catalog\Offer::class, 'priceDiscount'],
		[\external\Document::class, 'customer'],
		[\external\Document::class, 'date'],
		[\invoicing\Line::class, 'accountNumber'],
		[\journal\JournalCode::class, 'code'],
		[\journal\JournalCode::class, 'color'],
		[\journal\JournalCode::class, 'name'],
		[\journal\Operation::class, 'description'],
		[\journal\Operation::class, 'document'],
		[\journal\Operation::class, 'thirdParty'],
		[\journal\Pattern::class, 'name'],
		[\learning\Date::class, 'minutes'],
		[\learning\DateEnrollment::class, 'attendedMinutes'],
		[\map\Bed::class, 'name'],
		[\payment\Payment::class, 'amountIncludingVat'],
		[\plant\Variety::class, 'numberPlantKilogram'],
		[\plant\Variety::class, 'supplierPlant'],
		[\plant\Variety::class, 'supplierSeed'],
		[\plant\Variety::class, 'weightSeed1000'],
		[\product\Product::class, 'name'],
		[\product\Product::class, 'privateAccountNumber'],
		[\product\Product::class, 'privatePrice'],
		[\product\Product::class, 'privateStep'],
		[\product\Product::class, 'proAccountNumber'],
		[\product\Product::class, 'proPackaging'],
		[\product\Product::class, 'proPrice'],
		[\product\Product::class, 'proStep'],
		[\product\Product::class, 'reference'],
		[\product\Product::class, 'unit'],
		[\product\Unit::class, 'plural'],
		[\product\Unit::class, 'short'],
		[\product\Unit::class, 'singular'],
		[\proof\Proof::class, 'amount'],
		[\proof\Proof::class, 'date'],
		[\proof\Proof::class, 'folder'],
		[\proof\Proof::class, 'payer'],
		[\proof\Proof::class, 'paymentMethod'],
		[\proof\Proof::class, 'siren'],
		[\proof\Proof::class, 'thirdParty'],
		[\proof\Proof::class, 'vatByRate'],
		[\selling\Customer::class, 'discount'],
		[\selling\Grid::class, 'price'],
		[\selling\Item::class, 'vatRate'],
		[\selling\Sale::class, 'deliveredAt'],
		[\sequence\Crop::class, 'seedlingSeeds'],
		[\sequence\Crop::class, 'yieldExpected'],
		[\sequence\Sequence::class, 'bedWidth'],
		[\sequence\Sequence::class, 'name'],
		[\series\Cultivation::class, 'yieldExpected'],
		[\series\Series::class, 'areaTarget'],
		[\series\Series::class, 'lengthTarget'],
		[\series\Series::class, 'name'],
		[\shop\Department::class, 'name'],
		[\thirdParty\ThirdParty::class, 'contactEmail'],
		[\thirdParty\ThirdParty::class, 'contactName'],
		[\thirdParty\ThirdParty::class, 'contactPhone'],
		[\thirdParty\ThirdParty::class, 'country'],
		[\thirdParty\ThirdParty::class, 'customerAccountNumber'],
		[\thirdParty\ThirdParty::class, 'firstNames'],
		[\thirdParty\ThirdParty::class, 'hasSupplierVatOnPayment'],
		[\thirdParty\ThirdParty::class, 'lastName'],
		[\thirdParty\ThirdParty::class, 'legalCityCode'],
		[\thirdParty\ThirdParty::class, 'legalName'],
		[\thirdParty\ThirdParty::class, 'name'],
		[\thirdParty\ThirdParty::class, 'profession'],
		[\thirdParty\ThirdParty::class, 'siren'],
		[\thirdParty\ThirdParty::class, 'siret'],
		[\thirdParty\ThirdParty::class, 'supplierAccountNumber'],
		[\thirdParty\ThirdParty::class, 'type'],
		[\thirdParty\ThirdParty::class, 'user'],
		[\thirdParty\ThirdParty::class, 'vatNumber'],
		[\toolbox\CompositionSpecies::class, 'price'],
		[\toolbox\CompositionSpecies::class, 'weight'],
		[\website\Menu::class, 'label'],
		[\website\News::class, 'publishedAt'],
		[\website\News::class, 'title'],
		[\work\Method::class, 'name'],
		[\work\Supplier::class, 'name'],
		[\work\Tool::class, 'action'],
		[\work\Tool::class, 'stock'],
	];

	public function setUp() {

		\util\UtilSetting::setQuickFieldResolver(fn(\Element $e, string $property, ?\PropertyDescriber $d, string $url, array $hidden): ?string => QuickSheetUi::resolve($e, $property, $d, $url, $hidden));

	}

	public function tearDown() {

		\util\UtilSetting::setQuickFieldResolver(NULL);

	}

	public function testTheQuickTitleIsEncoded() {

		$html = new \util\FormUi()->quick($this->getSeries(), 'areaTarget');

		$this->assertTrue(str_contains($html, 'Courgette &lt;précoce&gt;'), 'le nom de la série, encodé');
		$this->assertFalse(str_contains($html, 'Courgette <précoce>'), 'jamais en clair');
		$this->assertTrue(str_contains($html, ' data-quick-own '), 'Lime.Quick pose la feuille sans liste déroulante');

	}

	public function testTheQuickTitleOfAVarietyNamesIt() {

		$eVariety = new \plant\Variety([
			'id' => 1,
			'name' => 'Germidour',
			'weightSeed1000' => 3.2,
		]);

		$html = new \util\FormUi()->quick($eVariety, 'weightSeed1000');

		$this->assertEquals(1, preg_match('/<h3 [^>]*>Germidour<\/h3>/', $html), 'la tête nomme la variété');

	}

	/**
	 * Sans `quickTitle`, la tête porte le libellé et en est le `<label>`, relié au champ : le libellé ne s'écrit pas deux
	 * fois.
	 */
	public function testWithoutQuickTitleTheTitleLabelsTheField() {

		$html = new \util\FormUi()->quick($this->getSeries(), 'name');

		$this->assertEquals(1, preg_match('/<h3 [^>]*><label for="([^"]+)">Nom de la série<\/label><\/h3>/', $html, $match), 'la tête est le libellé');
		$this->assertEquals(1, substr_count($html, ' id="'.$match[1].'"'), 'relié au champ');
		$this->assertEquals(1, substr_count($html, 'Nom de la série'), 'une seule fois');

	}

	public function testANumberIsTypedOnTheKeypad() {

		$this->assertTrue(QuickSheetUi::isNumber(\series\SeriesUi::p('areaTarget')), 'un entier avec son unité');
		$this->assertTrue(QuickSheetUi::isNumber(\series\SeriesUi::p('lengthTarget')), 'un entier court');
		$this->assertTrue(QuickSheetUi::isNumber(\plant\VarietyUi::p('weightSeed1000')), 'un décimal');
		$this->assertFalse(QuickSheetUi::isNumber(\series\SeriesUi::p('name')), 'un texte');
		$this->assertFalse(QuickSheetUi::isNumber(\plant\VarietyUi::p('supplierSeed')), 'une référence');
		$this->assertFalse(QuickSheetUi::isNumber(\series\SeriesUi::p('season')), 'un entier que le describer rend par son champ');

	}

	public function testTheConfirmTravelsWithTheForm() {

		$eSeries = $this->getSeries();

		$d = \series\SeriesUi::p('name');
		$d->quickConfirm = fn(\series\Series $e) => s("Renommer {value} ?", $e['name']);

		$html = QuickSheetUi::resolve($eSeries, 'name', $d, '/@module/series/Series/doQuick', ['id' => 1, 'property' => 'name']);

		$this->assertTrue(str_contains($html, 'data-quick-sheet-confirm="'.encode(s("Renommer {value} ?", $eSeries['name'])).'"'));

	}

	public function testAnEditorKeepsTheBubble() {

		$d = \series\SeriesUi::p('name');
		$d->type = 'editor24';

		$this->assertEquals(NULL, QuickSheetUi::resolve($this->getSeries(), 'name', $d, '/@module/series/Series/doQuick', ['id' => 1, 'property' => 'name']));

	}

	/**
	 * La feuille est la modification rapide par défaut : le prénom d'un compte, qu'aucun describer n'ouvre, s'y ouvre.
	 */
	public function testAnyPropertyOpensTheSheet() {

		$eUser = new \user\User([
			'id' => 1,
			'firstName' => 'Anatole',
		]);

		$this->assertEquals(NULL, \user\UserUi::p('firstName')->quickSheet, 'aucune clé');
		$this->assertTrue(str_contains((string)QuickSheetUi::resolve($eUser, 'firstName', \user\UserUi::p('firstName'), '/@module/user/User/doQuick', ['id' => 1, 'property' => 'firstName']), ' data-quick-own '), 'la feuille');

	}

	/**
	 * Le describer exclut une propriété de la feuille, qui garde la bulle, et pas son module : une autre propriété d'une
	 * série s'ouvre toujours dans la feuille.
	 */
	public function testTheDescriberExcludesTheSheet() {

		$eSeries = $this->getSeries();
		$eSeries['cycle'] = \series\Series::PERENNIAL;
		$eSeries['perennialLifetime'] = 3;

		$d = \series\SeriesUi::p('perennialLifetime');
		$this->assertTrue(str_contains((string)QuickSheetUi::resolve($eSeries, 'perennialLifetime', $d, '/@module/series/Series/doQuick', ['id' => 1, 'property' => 'perennialLifetime']), ' data-quick-own '), 'sans clé, la feuille');

		$d->quickSheet = FALSE;
		$this->assertEquals(NULL, QuickSheetUi::resolve($eSeries, 'perennialLifetime', $d, '/@module/series/Series/doQuick', ['id' => 1, 'property' => 'perennialLifetime']), 'exclue, la bulle');

		$this->assertTrue(str_contains((string)QuickSheetUi::resolve($eSeries, 'name', \series\SeriesUi::p('name'), '/@module/series/Series/doQuick', ['id' => 1, 'property' => 'name']), ' data-quick-own '), 'le nom de la série reste dans la feuille');

	}

	/**
	 * La date de réception d'une échéance réglée d'un contrat d'AMAP s'ouvre dans la feuille, qui poste la date à
	 * `doQuick`.
	 */
	public function testTheReceivedDateOfAnInstalmentOpensTheSheet() {

		$d = \amap\SubscriptionPaymentUi::p('receivedAt');

		$this->assertEquals(NULL, $d->quickSheet, 'aucune clé, la feuille est le défaut');

		$html = (string)QuickSheetUi::resolve(new \amap\SubscriptionPayment(['id' => 1, 'receivedAt' => '2026-12-01']), 'receivedAt', $d, '/@module/amap/SubscriptionPayment/doQuick', ['id' => 1, 'property' => 'receivedAt']);

		$this->assertTrue(str_contains($html, ' data-quick-own '), 'la feuille');
		$this->assertTrue(str_contains($html, 'data-ajax-form="/@module/amap/SubscriptionPayment/doQuick"'), 'la feuille poste à doQuick');

	}

	/**
	 * La tête de chaque propriété ouverte se lit : un libellé en texte, ou `quickTitle`. Un libellé en HTML s'écrirait
	 * balises comprises dans la tête, qui l'encode. Un libellé en closure se lit sur l'élément, comme `resolve()` le lit.
	 */
	public function testEachPropertyHasATitle() {

		// Le tiers d'un justificatif se cherche dans la structure connectée, que son describer lit
		$eStructureConnected = \structure\Structure::hasConnected() ? \structure\Structure::getConnected() : NULL;
		\structure\Structure::setConnected(new \structure\Structure(['id' => 1, 'name' => 'Les Jardins']));

		foreach(self::PROPERTIES as [$class, $property]) {

			$d = $this->getDescriber($class, $property);

			// Un libellé qui ne se lit que sur l'élément ne compte plus quand la tête est posée
			if($d->quickTitle !== NULL) {
				$label = NULL;
			} else {
				$label = is_closure($d->label) ? ($d->label)($this->getElement($class)) : $d->label;
			}

			$this->assertTrue(
				$d->quickTitle !== NULL or (is_string($label) and $label === strip_tags($label)),
				$class.'::'.$property
			);

		}

		if($eStructureConnected === NULL) {
			\structure\Structure::resetConnected();
		} else {
			\structure\Structure::setConnected($eStructureConnected);
		}

	}

	/**
	 * Le nom et la référence d'une variante ouvrent la feuille, et leur libellé, une closure, se lit sur le produit ouvert :
	 * sur une variante, il ne se confond pas avec celui d'un produit simple.
	 */
	public function testTheTitleOfAVariantIsReadOnTheVariant() {

		$eProductVariant = $this->getElement(\product\Product::class);
		$eProductSimple = new \product\Product(['variantOf' => new \product\Product()]);

		foreach(['name', 'reference'] as $property) {

			$d = \product\ProductUi::p($property);

			$this->assertTrue(is_closure($d->label) and ($d->label)($eProductSimple) !== ($d->label)($eProductVariant), $property);
			$this->assertTrue(QuickSheetUi::resolve($eProductVariant, $property, $d, '/@module/product/Product/doQuick', ['id' => 1, 'property' => $property]) !== NULL, $property);

		}

	}

	/**
	 * Le texte d'une entrée de menu reçoit sa propre tête : le libellé seul ne nomme pas l'entrée, il passe au-dessus du
	 * champ.
	 */
	public function testTheTextOfAMenuEntryHasItsOwnTitle() {

		$d = \website\MenuUi::p('label');

		$this->assertTrue($d->quickTitle !== NULL and $d->quickTitle !== $d->label);

	}

	/**
	 * L'avertissement du nom d'un tiers se lit sous le champ, à la place que le formulaire donne à une information : la
	 * tête nomme le tiers et sert de libellé au champ.
	 */
	public function testTheWarningOfAThirdPartyNameIsUnderTheField() {

		$eThirdParty = new \thirdParty\ThirdParty([
			'id' => 1,
			'name' => 'La Juncha',
		]);
		$eThirdParty->setQuick(TRUE);

		$html = new \util\FormUi()->quick($eThirdParty, 'name');

		$this->assertEquals(1, preg_match('/<h3 [^>]*><label for="[^"]+">'.s("Nom du tiers").'<\/label><\/h3>/', $html), 'la tête nomme le tiers et sert de libellé');

		$field = strpos($html, 'name="name"');
		$warning = strpos($html, s("Attention, ce changement sera répercuté sur toutes les opérations déjà créées"));

		$this->assertTrue($field !== FALSE and $warning !== FALSE and $warning > $field, 'l\'avertissement sous le champ');

	}

	/**
	 * La recherche d'un SIREN ou d'un SIRET dans l'annuaire de l'administration (`MainPlace`, place.js) écoute la saisie
	 * et pose ce qu'elle trouve dans le groupe du champ (`data-wrapper`), que la feuille porte.
	 */
	public function testTheSirenSearchAnswersInTheSheet() {

		$eThirdParty = new \thirdParty\ThirdParty([
			'id' => 1,
			'siren' => NULL,
			'siret' => NULL,
		]);

		foreach(['siren' => 'MainPlace.querySiren(this);', 'siret' => 'MainPlace.querySiret(this);'] as $property => $oninput) {

			$html = new \util\FormUi()->quick($eThirdParty, $property);

			$this->assertEquals(1, preg_match('/<div [^>]*data-wrapper="'.$property.'"[^>]*>(.*)<\/form>/s', $html, $match), $property.' : le groupe du champ');
			$this->assertTrue(str_contains($match[1], 'oninput="'.$oninput.'"'), $property.' : la saisie lance la recherche');
			$this->assertTrue(str_contains($match[1], 'class="util-block '.$property.'-found hide mt-1"'), $property.' : le bloc trouvé dans le groupe');
			$this->assertTrue(str_contains($match[1], 'class="'.$property.'-unknown hide mt-1"'), $property.' : le bloc non trouvé dans le groupe');

		}

	}

	/**
	 * La couleur d'un journal garde son sélecteur natif, et la feuille poste ce que la bulle postait.
	 */
	public function testTheColorOfAJournalKeepsItsPicker() {

		$eJournalCode = new \journal\JournalCode([
			'id' => 1,
			'color' => '#708090',
		]);

		\util\UtilSetting::setQuickFieldResolver(NULL);
		$bubble = $this->getPosted(new \util\FormUi()->quick($eJournalCode, 'color'));

		$this->setUp();
		$html = new \util\FormUi()->quick($eJournalCode, 'color');

		$this->assertTrue(str_contains($html, ' data-quick-own '), 'la feuille');
		$this->assertEquals(1, preg_match('/<h3 [^>]*><label for="([^"]+)">'.s("Couleur du journal").'<\/label><\/h3>/', $html, $match), 'la tête nomme la couleur du journal et sert de libellé');
		$this->assertEquals(1, preg_match('/<input [^>]*id="'.$match[1].'"[^>]*>/', $html, $input), 'relié au champ');
		$this->assertTrue(str_contains($input[0], 'type="color"'), 'le sélecteur de couleur du navigateur');
		$this->assertEquals($bubble, $this->getPosted($html));

	}

	/**
	 * Le code d'un journal et les libellés d'un compte et d'une immobilisation nomment, en tête de la feuille, ce qu'on
	 * modifie : leur libellé seul ne le dit pas.
	 */
	public function testTheTitleNamesWhatIsEdited() {

		$this->assertEquals(s("Code du journal"), \journal\JournalCodeUi::p('code')->quickTitle);
		$this->assertEquals(s("Libellé du compte"), \account\AccountUi::p('description')->quickTitle);
		$this->assertEquals(s("Libellé de l'immobilisation"), \asset\AssetUi::p('description')->quickTitle);
		$this->assertEquals(s("Date du justificatif"), \proof\ProofUi::p('date')->quickTitle);

	}

	/**
	 * Une date garde le champ du navigateur, date ou date et heure, sous son libellé et avec OK, sans pavé, et la feuille
	 * poste ce que la bulle postait. La date d'un justificatif nomme le justificatif en tête, qui sert de libellé au
	 * champ.
	 */
	public function testADateKeepsTheFieldOfTheBrowser() {

		$cases = [
			[new \external\Document(['id' => 1, 'date' => '2026-12-01']), 'date', 'date', s("Date de vente"), NULL],
			[new \proof\Proof(['id' => 1, 'date' => '2026-12-01']), 'date', 'date', s("Date du justificatif"), NULL],
			[$this->getSale(new \shop\Date()), 'deliveredAt', 'date', s("Date de vente"), NULL],
			[new \website\News(['id' => 1, 'publishedAt' => '2026-12-09 10:00:00']), 'publishedAt', 'datetime-local', s("Date de publication"), NULL],
		];

		foreach($cases as [$e, $property, $type, $title, $label]) {

			$case = $e::class.'::'.$property;

			\util\UtilSetting::setQuickFieldResolver(NULL);
			$bubble = $this->getPosted(new \util\FormUi()->quick($e, $property));

			$this->setUp();
			$html = new \util\FormUi()->quick($e, $property);

			$this->assertTrue(str_contains($html, ' data-quick-own '), $case.' : la feuille');

			if($label === NULL) {
				$this->assertEquals(1, preg_match('/<h3 [^>]*><label for="([^"]+)">'.$title.'<\/label><\/h3>/', $html, $match), $case.' : la tête est le libellé');
			} else {
				$this->assertEquals(1, preg_match('/<h3 [^>]*>'.$title.'<\/h3>/', $html), $case.' : la tête nomme ce qu\'on modifie');
				$this->assertEquals(1, preg_match('/<label for="([^"]+)" class="form-control-label">'.$label.'<\/label>/', $html, $match), $case.' : le libellé au-dessus du champ');
			}

			$this->assertEquals(1, preg_match('/<input [^>]*id="'.$match[1].'"[^>]*>/', $html, $input), $case.' : relié au champ');
			$this->assertTrue(str_contains($input[0], 'type="'.$type.'"'), $case.' : le champ '.$type.' du navigateur');
			$this->assertTrue(str_contains($html, 'util-keypad-submit') and str_contains($html, 'util-keypad-keys') === FALSE, $case.' : OK, sans pavé');
			$this->assertEquals($bubble, $this->getPosted($html), $case.' : la feuille poste ce que la bulle postait');

		}

	}

	/**
	 * Une tête qui nomme déjà le champ (`quickTitleIsLabel`) en est le libellé, relié à lui, et le libellé ne se répète
	 * pas au-dessus : « Date du justificatif » suffit, « Date » en dessous ne dit rien de plus. Ce sont les feuilles que
	 * le code publié nomme ; l'adresse de facturation électronique se vérifie dans son package
	 * (pdp/AddressQuickSheet).
	 */
	public function testTheTitleThatNamesTheFieldLabelsIt() {

		$eThirdParty = new \thirdParty\ThirdParty(['id' => 1, 'name' => 'La Juncha']);
		$eThirdParty->setQuick(TRUE);

		$cases = [
			[new \account\Account(['id' => 1, 'description' => 'Semences']), 'description', s("Libellé du compte"), s("Libellé")],
			[new \asset\Asset(['id' => 1, 'description' => 'Tracteur']), 'description', s("Libellé de l'immobilisation"), s("Libellé")],
			[new \journal\JournalCode(['id' => 1, 'code' => 'VTE']), 'code', s("Code du journal"), s("Code")],
			[new \journal\JournalCode(['id' => 1, 'color' => '#708090']), 'color', s("Couleur du journal"), s("Couleur")],
			[new \journal\JournalCode(['id' => 1, 'name' => 'Ventes']), 'name', s("Nom du journal"), s("Nom")],
			[new \journal\Pattern(['id' => 1, 'name' => 'Plein de carburant']), 'name', s("Nom de la trame"), s("Nom")],
			[$eThirdParty, 'name', s("Nom du tiers"), s("Nom")],
			[new \proof\Proof(['id' => 1, 'date' => '2026-12-01']), 'date', s("Date du justificatif"), s("Date")],
			[new \work\Tool(['id' => 1, 'stock' => 3]), 'stock', s("En stock"), s("Quantité en stock à la ferme")],
		];

		foreach($cases as [$e, $property, $title, $label]) {

			$case = $e::class.'::'.$property;
			$d = $this->getDescriber($e::class, $property);

			$this->assertTrue($d->quickTitleIsLabel === TRUE, $case.' : la marque');
			$this->assertEquals($label, $d->label, $case.' : le libellé du describer');

			$html = new \util\FormUi()->quick($e, $property);

			$this->assertEquals(1, preg_match('/<h3 [^>]*><label for="([^"]+)">'.preg_quote(encode($title), '/').'<\/label><\/h3>/', $html, $match), $case.' : la tête est le libellé');
			$this->assertEquals(1, preg_match_all('/<(?:input|select|textarea) [^>]*id="'.preg_quote($match[1], '/').'"/', $html), $case.' : relié au champ');
			$this->assertEquals(0, substr_count($html, 'form-control-label'), $case.' : aucun libellé au-dessus du champ');
			$this->assertEquals(0, preg_match('/>'.preg_quote(encode($label), '/').'</', $html), $case.' : le libellé ne s\'affiche plus');

		}

	}

	/**
	 * Une tête qui ne nomme pas le champ, sans la marque, laisse le libellé au-dessus de lui : l'entrée de menu dit
	 * l'objet, « Texte » dit le champ.
	 */
	public function testATitleThatNamesTheElementKeepsTheLabel() {

		$this->assertTrue(\website\MenuUi::p('label')->quickTitleIsLabel !== TRUE, 'pas de marque');

		$html = new \util\FormUi()->quick(new \website\Menu(['id' => 1, 'label' => 'Accueil']), 'label');

		$this->assertEquals(1, preg_match('/<h3 [^>]*>'.s("Entrée du menu").'<\/h3>/', $html), 'la tête nomme l\'entrée');
		$this->assertEquals(1, preg_match('/<label for="([^"]+)" class="form-control-label">'.s("Texte").'<\/label>/', $html, $match), 'le libellé au-dessus du champ');
		$this->assertEquals(1, preg_match_all('/<(?:input|select|textarea) [^>]*id="'.preg_quote($match[1], '/').'"/', $html), 'relié au champ');

	}

	/**
	 * L'abréviation d'une unité n'a qu'un nom, « Abréviation » : le libellé du describer, que la colonne de la liste lit
	 * aussi. Sans quickTitle, la feuille le prend pour tête, relié au champ, comme toute feuille sans tête.
	 */
	public function testTheShortNameOfAUnitHasASingleName() {

		$d = \product\UnitUi::p('short');

		$this->assertEquals(s("Abréviation"), $d->label, 'le libellé du describer');
		$this->assertTrue($d->quickTitle === NULL, 'pas de tête à part');
		$this->assertTrue($d->quickTitleIsLabel !== TRUE, 'pas de marque');

		$html = new \util\FormUi()->quick(new \product\Unit(['id' => 1, 'short' => 'b.']), 'short');

		$this->assertEquals(1, preg_match('/<h3 [^>]*><label for="([^"]+)">'.s("Abréviation").'<\/label><\/h3>/', $html, $match), 'la tête est le libellé');
		$this->assertEquals(1, preg_match_all('/<input [^>]*id="'.preg_quote($match[1] ?? '', '/').'"/', $html), 'relié au champ');
		$this->assertEquals(0, substr_count($html, 'form-control-label'), 'aucun libellé au-dessus du champ');
		$this->assertEquals(0, substr_count($html, s("Version courte")), 'un seul nom');

	}

	/**
	 * Un champ qui rend lui-même son libellé (`quickSheetLabel = FALSE`) n'en reçoit pas de la feuille, dont la tête garde
	 * `quickTitle` ; sans `quickTitle`, le libellé passerait dans la tête et la marque est refusée.
	 */
	public function testAFieldThatRendersItsLabelGetsNoneFromTheSheet() {

		$eSeries = $this->getSeries();

		$d = \series\SeriesUi::p('areaTarget');
		$this->assertTrue(str_contains((string)QuickSheetUi::resolve($eSeries, 'areaTarget', $d, '/@module/series/Series/doQuick', ['id' => 1, 'property' => 'areaTarget']), 'class="form-control-label"'), 'sans la marque, le libellé au-dessus du champ');

		$d->quickSheetLabel = FALSE;
		$html = (string)QuickSheetUi::resolve($eSeries, 'areaTarget', $d, '/@module/series/Series/doQuick', ['id' => 1, 'property' => 'areaTarget']);

		$this->assertEquals(1, preg_match('/<h3 [^>]*>Courgette &lt;précoce&gt;<\/h3>/', $html), 'la tête garde quickTitle');
		$this->assertEquals(0, substr_count($html, 'form-control-label'), 'aucun libellé posé par la feuille');

		$d = \series\SeriesUi::p('name');
		$d->quickSheetLabel = FALSE;

		try {
			QuickSheetUi::resolve($eSeries, 'name', $d, '/@module/series/Series/doQuick', ['id' => 1, 'property' => 'name']);
			$this->assertTrue(FALSE, 'sans quickTitle, la marque est refusée');
		} catch(\Exception $e) {
			$this->assertEquals('quickSheetLabel needs a quickTitle, the head would repeat the label the field renders', $e->getMessage());
		}

	}

	/**
	 * Dans la feuille de la seule TVA d'un achat, « dont TVA » est le libellé du bloc des taux, que l'interrupteur
	 * « TVA autoliquidée » masque avec eux (proof.css) : la feuille n'en pose pas un second au-dessus, que rien ne
	 * masquerait. Le groupe de la feuille porte seul la propriété, où le serveur rattache son refus.
	 */
	public function testTheVatLabelOfAProofHidesWithItsRates() {

		$this->assertTrue(\proof\ProofUi::p('vatByRate')->quickSheetLabel === FALSE, 'la marque du describer');

		foreach([\proof\Proof::IN => 'un achat', \proof\Proof::OUT => 'une vente'] as $direction => $case) {

			$eProof = $this->getProof();
			$eProof['direction'] = $direction;
			$eProof['vatAutoLiquidation'] = FALSE;
			$eProof['amount'] = 120.0;
			$eProof['currency'] = 'EUR';
			$eProof['vatByRate'] = [['rate' => 20.0, 'amount' => 20.0]];
			$eProof->setQuick(TRUE);

			$html = new \util\FormUi()->quick($eProof, 'vatByRate');

			$this->assertEquals(1, preg_match('/<h3 [^>]*>Facture La Juncha<\/h3>/', $html), $case.' : la tête nomme le justificatif');
			$this->assertEquals(1, substr_count($html, '>'.s("dont TVA").'</label>'), $case.' : « dont TVA » une fois');
			$this->assertEquals(1, substr_count($html, 'data-wrapper="vatByRate"'), $case.' : la propriété sur le seul groupe de la feuille');

			if($direction === \proof\Proof::IN) {
				$this->assertEquals(1, preg_match('/<div class="proof-vat-quick-rates"><div data-wrapper="" [^>]*><label +class="form-control-label">'.s("dont TVA").'<\/label>/', $html), $case.' : « dont TVA » dans le bloc des taux');
				$this->assertTrue(strpos($html, 'proof-vat-quick-rates') < strpos($html, 'data-wrapper="vatAutoLiquidation"'), $case.' : les taux avant l\'interrupteur');
			}

		}

	}

	/**
	 * Des rangs à choix n'ont pas de champ que la tête puisse viser : la marque y est refusée, sans quoi leur libellé de
	 * groupe, non lié, disparaîtrait.
	 */
	public function testChoiceRowsRefuseTheMark() {

		$eThirdParty = new \thirdParty\ThirdParty(['id' => 1, 'type' => \thirdParty\ThirdParty::NATURAL]);

		// Le champ se rend d'après le describer du module : la sorte d'un tiers est en rangs à choix
		$d = \thirdParty\ThirdPartyUi::p('type');
		$d->quickTitle = s("Sorte du tiers");
		$d->quickTitleIsLabel = TRUE;

		$this->assertEquals('radio', $d->field, 'des rangs à choix');

		try {
			QuickSheetUi::resolve($eThirdParty, 'type', $d, '/@module/thirdParty/ThirdParty/doQuick', ['id' => 1, 'property' => 'type']);
			$this->assertTrue(FALSE, 'la marque sur des rangs à choix est refusée');
		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'quickTitleIsLabel'), 'la marque sur des rangs à choix est refusée');
		}

	}

	/**
	 * Des rangs à choix, radios ou oui et non, gardent leurs rangs sous leur libellé de groupe, avec OK, sans pavé, et
	 * la feuille poste ce que la bulle postait. La tête nomme l'élément qu'on modifie, l'immobilisation, le justificatif
	 * ou le tiers : le libellé seul ne le dit pas, et des rangs refusent la marque qui le ferait tête.
	 */
	public function testChoiceRowsNameTheElement() {

		$eThirdParty = new \thirdParty\ThirdParty([
			'id' => 1,
			'name' => 'La Juncha <bio>',
			'type' => NULL,
			'lastName' => NULL,
			'firstNames' => NULL,
			'hasSupplierVatOnPayment' => FALSE,
		]);
		$eThirdParty->setQuick(TRUE);

		$eProofFolder = $this->getProof();
		$eProofFolder['folder'] = \proof\Proof::INSURANCE;
		$eProofFolder['customFolder'] = new \proof\Folder();
		$eProofFolder['cFolder'] = new \Collection();
		$eProofFolder['isErasableOutsideFolder'] = FALSE;

		$eProofPayment = $this->getProof();
		$eProofPayment['paymentMethod'] = \proof\Proof::CARD;

		// Qui a payé se dit par le nom de la structure et celui de qui a déposé, que la fiche prépare
		$eProofPayer = $this->getProof();
		$eProofPayer['payer'] = \proof\Proof::STRUCTURE;
		$eProofPayer['eThirdPartyAssociate'] = new \thirdParty\ThirdParty();

		$eStructureConnected = \structure\Structure::hasConnected() ? \structure\Structure::getConnected() : NULL;
		\structure\Structure::setConnected(new \structure\Structure(['id' => 1, 'name' => 'Les Jardins']));

		$cases = [
			[new \asset\Asset(['id' => 1, 'description' => 'Tracteur <neuf>', 'acquisitionVat' => TRUE]), 'acquisitionVat', 'Tracteur <neuf>', s("TVA déduite lors de l'acquisition ?"), 3],
			[$eProofFolder, 'folder', 'Facture La Juncha', s("Dossier"), 5],
			[$eProofPayment, 'paymentMethod', 'Facture La Juncha', s("Règlement"), 7],
			[$eProofPayer, 'payer', 'Facture La Juncha', s("Payé par"), 2],
			[$eThirdParty, 'type', 'La Juncha <bio>', s("Nature"), 2],
			[$eThirdParty, 'hasSupplierVatOnPayment', 'La Juncha <bio>', s("TVA sur les encaissements"), 2],
		];

		foreach($cases as [$e, $property, $title, $label, $rows]) {

			$case = $e::class.'::'.$property;

			\util\UtilSetting::setQuickFieldResolver(NULL);
			$bubble = $this->getPosted(new \util\FormUi()->quick($e, $property));

			$this->setUp();
			$html = new \util\FormUi()->quick($e, $property);

			$this->assertTrue(str_contains($html, ' data-quick-own '), $case.' : la feuille');
			$this->assertEquals(1, preg_match('/<h3 [^>]*>'.preg_quote(encode($title), '/').'<\/h3>/', $html), $case.' : la tête nomme l\'élément, encodé');
			$this->assertEquals(1, preg_match('/<label class="form-control-label">'.preg_quote($label, '/').'<\/label>/', $html), $case.' : le libellé du groupe au-dessus des rangs');
			$this->assertEquals($rows, preg_match_all('/<input (?=[^>]*type="radio")[^>]*name="'.$property.'"/', $html), $case.' : les rangs');
			$this->assertTrue(str_contains($html, 'util-keypad-submit') and str_contains($html, 'util-keypad-keys') === FALSE, $case.' : OK, sans pavé');
			$this->assertEquals($bubble, $this->getPosted($html), $case.' : la feuille poste ce que la bulle postait');

		}

		if($eStructureConnected === NULL) {
			\structure\Structure::resetConnected();
		} else {
			\structure\Structure::setConnected($eStructureConnected);
		}

	}

	/**
	 * Une autocomplétion garde son champ dans la feuille, avec sa liste, et la tête, le libellé de la propriété, en est le
	 * `<label>`. La feuille poste ce que la bulle postait. Ce qui suit le champ, comme l'avertissement d'un compte de
	 * produit, reste dans son groupe.
	 */
	public function testAnAutocompleteKeepsItsFieldInTheSheet() {

		$eStructureConnected = \structure\Structure::hasConnected() ? \structure\Structure::getConnected() : NULL;
		\structure\Structure::setConnected(new \structure\Structure(['id' => 1, 'name' => 'Les Jardins']));

		$cases = [
			[new \external\Document(['id' => 1, 'customer' => new \selling\Customer()]), 'customer', s("Client")],
			[new \invoicing\Line(['id' => 1, 'accountNumber' => NULL]), 'accountNumber', s("Numéro de compte")],
			[new \journal\Operation(['id' => 1, 'description' => 'Semences']), 'description', s("Libellé")],
			[new \journal\Operation(['id' => 1, 'thirdParty' => new \thirdParty\ThirdParty()]), 'thirdParty', s("Tiers")],
			[new \proof\Proof(['id' => 1, 'thirdParty' => new \thirdParty\ThirdParty()]), 'thirdParty', s("Tiers")],
			[new \thirdParty\ThirdParty(['id' => 1, 'profession' => 'Maraîcher', 'naf' => NULL]), 'profession', s("Profession ou qualité")],
			[new \product\Product(['id' => 1, 'privateAccountNumber' => NULL]), 'privateAccountNumber', s("Numéro de compte pour particuliers")],
			[new \product\Product(['id' => 1, 'proAccountNumber' => NULL]), 'proAccountNumber', s("Numéro de compte pour professionnels")],
		];

		foreach($cases as [$e, $property, $title]) {

			$case = $e::class.'::'.$property;

			\util\UtilSetting::setQuickFieldResolver(NULL);
			$bubble = $this->getAutocompletePosted(new \util\FormUi()->quick($e, $property));

			$this->setUp();
			$html = new \util\FormUi()->quick($e, $property);

			$this->assertTrue(str_contains($html, ' data-quick-own '), $case.' : la feuille');
			$this->assertEquals(1, preg_match('/<h3 [^>]*><label for="([^"]+)">'.preg_quote($title, '/').'<\/label><\/h3>/', $html, $match), $case.' : la tête est le libellé');
			$this->assertEquals(1, preg_match('/<input (?=[^>]*data-autocomplete-url=")(?=[^>]*data-autocomplete-items="([^"]+)")[^>]*\sid="'.preg_quote($match[1] ?? '', '/').'"/', $html, $items), $case.' : relié au champ d\'autocomplétion');
			$this->assertTrue(str_contains($html, '<div class="autocomplete-items  " id="'.($items[1] ?? '').'">'), $case.' : sa liste dans la feuille');
			$this->assertEquals(1, substr_count($html, '>'.$title.'<'), $case.' : le libellé une seule fois');
			$this->assertEquals($bubble, $this->getAutocompletePosted($html), $case.' : la feuille poste ce que la bulle postait');

		}

		// L'avertissement d'un compte de produit reste dans le groupe du champ, avant sa liste
		$html = new \util\FormUi()->quick(new \product\Product(['id' => 1, 'privateAccountNumber' => NULL, 'propertiesBreakdown' => ['privateAccountNumber']]), 'privateAccountNumber');

		$this->assertEquals(1, preg_match('/<div [^>]*data-wrapper="privateAccountNumber"[^>]*>(.*)<\/form>/s', $html, $group), 'le groupe du champ');
		$this->assertTrue(str_contains($group[1] ?? '', 'id="hint-privateAccountNumber"'), 'l\'avertissement de classe dans le groupe');
		$this->assertTrue(str_contains($group[1] ?? '', 'account-breakdown-hint'), 'le rappel 7011-7014 dans le groupe');

		if($eStructureConnected === NULL) {
			\structure\Structure::resetConnected();
		} else {
			\structure\Structure::setConnected($eStructureConnected);
		}

	}

	/**
	 * Retirer la TVA sur les encaissements d'un fournisseur se confirme, la poser non : la question part avec la
	 * feuille, comme elle partait avec le bouton de la bulle.
	 */
	public function testTheConfirmOfASupplierVatOnPaymentTravelsWithTheSheet() {

		$message = s("Les factures de ce fournisseur qui ne sont pas encore réglées resteront déduites à leur règlement. Les factures suivantes seront déduites à la date que chacune indique. Voulez-vous continuer ?");

		foreach([TRUE => 1, FALSE => 0] as $value => $expected) {

			$eThirdParty = new \thirdParty\ThirdParty([
				'id' => 1,
				'name' => 'Le Grenier',
				'hasSupplierVatOnPayment' => (bool)$value,
			]);

			\util\UtilSetting::setQuickFieldResolver(NULL);
			$bubble = new \util\FormUi()->quick($eThirdParty, 'hasSupplierVatOnPayment');

			$this->setUp();
			$html = new \util\FormUi()->quick($eThirdParty, 'hasSupplierVatOnPayment');

			$this->assertEquals($expected, substr_count($bubble, 'data-confirm="'.encode($message).'"'), 'la bulle, '.$value);
			$this->assertEquals($expected, substr_count($html, 'data-quick-sheet-confirm="'.encode($message).'"'), 'la feuille, '.$value);

		}

	}

	/**
	 * Le formulaire d'une vente de la boutique à date de livraison masque sa date, qui suit la boutique. La modification
	 * rapide n'ouvre que cette date : la feuille la montre, comme la bulle le faisait.
	 */
	public function testTheDateOfAShopSaleShowsInTheSheet() {

		$eSale = $this->getSale(new \shop\Date(['id' => 1, 'deliveryDate' => '2026-12-07']));

		$this->assertEquals('hide', (\selling\SaleUi::p('deliveredAt')->group)($eSale)['class'], 'masquée dans le formulaire');

		$eSale->setQuick(TRUE);

		$html = new \util\FormUi()->quick($eSale, 'deliveredAt');

		$this->assertEquals(1, preg_match('/<div class="([^"]*)" data-wrapper="deliveredAt"/', $html, $match), 'le groupe du champ');
		$this->assertFalse(in_array('hide', explode(' ', $match[1]), TRUE), 'montrée dans la feuille');

	}

	private function getProof(): \proof\Proof {

		return new \proof\Proof([
			'id' => 1,
			'name' => 'Facture La Juncha',
			'fileName' => 'juncha.pdf',
		]);

	}

	private function getSale(\shop\Date $eDate): \selling\Sale {

		return new \selling\Sale([
			'id' => 1,
			'profile' => \selling\Sale::SALE,
			'deliveredAt' => '2026-12-07',
			'shop' => $eDate->empty() ? new \shop\Shop() : new \shop\Shop(['id' => 1]),
			'shopDate' => $eDate,
		]);

	}

	/**
	 * Le groupe du champ porte les attributs du describer : le nombre de graines d'un semis direct se dit par trou, et
	 * crop.css masque ce qui se dit par plant.
	 */
	public function testTheSheetCarriesTheGroupOfTheDescriber() {

		$eCrop = new \sequence\Crop([
			'id' => 1,
			'seedling' => \sequence\Crop::SOWING,
			'seedlingSeeds' => 2,
		]);

		$html = new \util\FormUi()->quick($eCrop, 'seedlingSeeds');

		$this->assertEquals(1, preg_match('/<div [^>]*data-wrapper="seedlingSeeds" data-action="sowing">/', $html), 'le mode d\'implantation sur le groupe');
		$this->assertEquals(1, preg_match('/<h3 [^>]*>'.s("Semences").'<\/h3>/', $html), 'la tête en texte');

	}

	/**
	 * L'objectif de rendement se dit dans l'unité de récolte de la culture, comme sur l'écran qui l'ouvre.
	 */
	public function testTheYieldCarriesTheUnitOfTheHarvest() {

		foreach([new \sequence\Crop(['id' => 1, 'mainUnit' => \sequence\Crop::BUNCH, 'yieldExpected' => 3.0]), new \series\Cultivation(['id' => 1, 'mainUnit' => \series\Cultivation::BUNCH, 'yieldExpected' => 3.0])] as $e) {

			$html = new \util\FormUi()->quick($e, 'yieldExpected');

			$this->assertEquals(1, preg_match('/<span class="util-keypad-unit">'.s("botte").'&nbsp;\/ m²<\/span>/', $html), $e::class);

		}

	}

	/**
	 * Les nombres dont le describer passe par des closures, unité, attributs, valeur ou texte sous le champ, se tapent au
	 * pavé comme les autres : la case et les touches que le type admet, une tête qui nomme ce qu'on modifie, et la feuille
	 * poste ce que la bulle postait.
	 */
	public function testANumberOfClosuresIsTypedOnTheKeypad() {

		$eStructure = $this->getStructure(\product\Configuration::EXCLUDING);
		$eProduct = $this->getProduct($eStructure);

		$eOffer = new \catalog\Offer([
			'id' => 1,
			'structure' => $eStructure,
			'type' => \catalog\Offer::PRO,
			'product' => $eProduct,
			'price' => 2.5,
			'priceInitial' => NULL,
			'priceSource' => \catalog\Offer::OFFER,
			'priceSteps' => [],
			'packaging' => 6.0,
		]);
		$eOffer->setQuick(TRUE);

		$ePayment = new \payment\Payment([
			'id' => 1,
			'structure' => $eStructure,
			'method' => new \payment\Method(['id' => 1, 'name' => 'Chèque <banque>']),
			'amountIncludingVat' => 12.5,
		]);

		$eItem = new \selling\Item([
			'id' => 1,
			'structure' => $eStructure,
			'name' => 'Carotte <botte>',
			'vatRate' => 5.5,
			'sale' => new \selling\Sale(['id' => 1, 'type' => \selling\Sale::PRO, 'taxes' => \selling\Sale::EXCLUDING, 'hasVat' => TRUE]),
		]);

		$eCompositionSpecies = $this->getCompositionSpecies();

		$cases = [
			[$eOffer, 'price', 'Carotte <botte>', TRUE],
			[$eOffer, 'packaging', 'Carotte <botte>', TRUE],
			[$ePayment, 'amountIncludingVat', 'Chèque <banque>', TRUE],
			[$eItem, 'vatRate', 'Carotte <botte>', TRUE],
			[$eProduct, 'privateStep', s("Multiple de vente aux particuliers"), TRUE],
			[$eProduct, 'proStep', s("Multiple de vente aux professionnels"), TRUE],
			[$eProduct, 'proPackaging', s("Colis de base"), TRUE],
			[$eCompositionSpecies, 'price', 'Carotte <ronde>, prix par botte', TRUE],
			[$eCompositionSpecies, 'weight', 'Carotte <ronde>, poids par botte', TRUE],
		];

		foreach($cases as [$e, $property, $title, $comma]) {

			$case = $e::class.'::'.$property;

			\util\UtilSetting::setQuickFieldResolver(NULL);
			$bubble = $this->getPosted(new \util\FormUi()->quick($e, $property));

			$this->setUp();
			$html = new \util\FormUi()->quick($e, $property);

			$this->assertTrue(str_contains($html, ' data-quick-own '), $case.' : la feuille');
			$this->assertEquals(1, preg_match('/<h3 [^>]*>(?:<label for="[^"]+">)?'.preg_quote(encode($title), '/').'(?:<\/label>)?<\/h3>/', $html), $case.' : la tête, encodée');
			$this->assertTrue(str_contains($html, 'util-keypad-field-plain') and str_contains($html, 'util-keypad-keys'), $case.' : la case et les touches du pavé');
			$this->assertEquals($comma, str_contains($html, 'data-key="comma"'), $case.' : la virgule d\'un décimal');
			$this->assertEquals($bubble, $this->getPosted($html), $case.' : la feuille poste ce que la bulle postait');

		}

		$this->resetStructure($eStructure);

	}

	/**
	 * Un nombre désactivé garde la bulle : le multiple de vente d'un produit qui ne se vend pas à cette clientèle, que la
	 * fiche du produit n'ouvre d'ailleurs pas. Vendu, il s'ouvre dans la feuille.
	 */
	public function testADisabledNumberKeepsTheBubble() {

		$eStructure = $this->getStructure(\product\Configuration::EXCLUDING);
		$eProduct = $this->getProduct($eStructure);

		foreach(['proStep' => 'pro', 'proPackaging' => 'pro', 'privateStep' => 'private'] as $property => $for) {

			$eProduct[$for] = TRUE;
			$this->assertTrue(str_contains(new \util\FormUi()->quick($eProduct, $property), ' data-quick-own '), $property.' : vendu, la feuille');

			$eProduct[$for] = FALSE;
			$html = new \util\FormUi()->quick($eProduct, $property);
			$this->assertFalse(str_contains($html, ' data-quick-own '), $property.' : désactivé, pas de feuille');
			$this->assertTrue(str_contains($html, 'disabled="disabled"'), $property.' : la bulle, champ désactivé');

			$eProduct[$for] = TRUE;

		}

		$this->resetStructure($eStructure);

	}

	/**
	 * Un prix pro saisi toutes taxes comprises dit dessous le prix hors taxes enregistré, que `ProductPriceInput.weigh()`
	 * tient à jour à chaque `input`, celui que le pavé émet à chaque touche : il lit le taux sur le champ et le texte dans
	 * l'élément qui suit le groupe du champ. La feuille garde cet ordre, et poste la base du prix.
	 */
	public function testTheExcludingPriceFollowsTheKeypad() {

		$eStructure = $this->getStructure(\product\Configuration::INCLUDING);

		$eOffer = new \catalog\Offer([
			'id' => 1,
			'structure' => $eStructure,
			'type' => \catalog\Offer::PRO,
			'product' => $this->getProduct($eStructure),
			'price' => 2.5,
			'priceInitial' => NULL,
			'priceSource' => \catalog\Offer::OFFER,
			'priceSteps' => [],
		]);
		$eOffer->setQuick(TRUE);

		$html = new \util\FormUi()->quick($eOffer, 'price');

		$this->assertTrue(str_contains($html, ' data-quick-own '), 'la feuille');
		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
		$xpath = new \DOMXPath($document);

		$input = $xpath->query('//input[@name="price"]')->item(0);
		$this->assertEquals('5.5', $input->getAttribute('data-price-input-rate'), 'le champ porte le taux');
		$this->assertEquals('2.6375', $input->getAttribute('value'), 'le champ montre le prix toutes taxes comprises');

		$group = $xpath->query('ancestor::div[contains(concat(" ", @class, " "), " input-group ")]', $input)->item(0);
		$this->assertTrue($group->nextElementSibling !== NULL and $group->nextElementSibling->hasAttribute('data-price-input-info'), 'le texte du prix hors taxes suit le groupe du champ');

		$this->assertEquals(\product\Configuration::INCLUDING, $xpath->query('//input[@name="priceInput"]')->item(0)?->getAttribute('value'), 'la base du prix part avec lui');

		$this->resetStructure($eStructure);

	}

	/**
	 * La structure du décor, qui facture la TVA, avec la base de ses prix pro.
	 */
	private function getStructure(string $proPriceInput): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$this->assertTrue($eStructure->notEmpty(), 'la structure '.\structure\FixtureLib::F1.' du décor est absente : sème-la par structure/configure/fixtureAi write=1');
		$this->assertTrue($eStructure->conf()['hasVat'], 'la structure '.\structure\FixtureLib::F1.' du décor ne facture plus la TVA');

		$eStructure->conf(\product\Configuration::class)['proPriceInput'] = $proPriceInput;

		return $eStructure;

	}

	/**
	 * Les réglages se lisent une fois par processus : la base des prix pro de la structure du décor revient à la sienne.
	 */
	private function resetStructure(\structure\Structure $eStructure): void {

		$eStructure->conf(\product\Configuration::class)['proPriceInput'] = \product\ConfigurationLib::readByStructure($eStructure)['proPriceInput'];

	}

	/**
	 * Un produit vendu aux deux clientèles à 5,5 %, en bottes, construit en mémoire.
	 */
	private function getProduct(\structure\Structure $eStructure): \product\Product {

		$vat = array_search(5.5, \product\ProductSetting::getVatRates($eStructure));

		$this->assertTrue($vat !== FALSE, 'le taux de 5,5 % est inconnu du pays de la structure');

		return new \product\Product([
			'id' => 1,
			'structure' => $eStructure,
			'name' => 'Carotte <botte>',
			'variety' => NULL,
			'frozen' => FALSE,
			'variants' => 0,
			'variantOf' => new \product\Product(),
			'unit' => new \product\Unit(['id' => 1, 'singular' => 'botte', 'plural' => 'bottes', 'short' => NULL, 'approximate' => FALSE]),
			'vat' => $vat,
			'private' => TRUE,
			'privateStep' => 3.0,
			'pro' => TRUE,
			'proStep' => 2.0,
			'proPackaging' => 6.0,
		]);

	}

	/**
	 * Une espèce d'une composition de paniers, dont le prix et le poids sont saisis.
	 */
	private function getCompositionSpecies(): \toolbox\CompositionSpecies {

		return new \toolbox\CompositionSpecies([
			'id' => 1,
			'name' => NULL,
			'plant' => new \plant\Plant(['id' => 1, 'name' => 'Carotte <ronde>']),
			'plantReference' => new \reference\Plant(),
			'eUnit' => new \product\Unit(['id' => 1, 'singular' => 'botte', 'plural' => 'bottes', 'short' => NULL, 'approximate' => FALSE]),
			'price' => 1.2,
			'weight' => 0.4,
			'reference' => ['from' => \toolbox\CompositionLib::PRICE_TYPED, 'unitPrice' => 1.2],
			'weightReference' => ['from' => \toolbox\CompositionLib::WEIGHT_TYPED, 'weight' => 0.4],
		]);

	}

	/**
	 * Une liste déroulante garde son `select` dans la feuille, avec les options que la bulle proposait, sous son libellé ;
	 * la tête nomme l'élément qu'on modifie, encodé, et OK envoie à `doQuick` ce que la bulle envoyait.
	 */
	public function testADropDownListKeepsItsSelect() {

		$eStructure = new \structure\Structure([
			'id' => 1,
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'legalPostcode' => '26400',
		]);

		$eAccount = new \account\Account([
			'id' => 1,
			'class' => '706100',
			'description' => 'Ventes <bio>',
			'visible' => TRUE,
			'custom' => FALSE,
			'vatClass' => '445710',
			'vatRate' => 5.5,
			'financialYear' => new \financialYear\FinancialYear(['id' => 1, 'status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]),
			'journalCode' => new \journal\JournalCode(),
			'eStructure' => $eStructure,
			'cJournalCode' => new \Collection([
				new \journal\JournalCode(['id' => 1, 'name' => 'Ventes']),
				new \journal\JournalCode(['id' => 2, 'name' => 'Achats']),
			]),
		]);
		$eAccount->setQuick(TRUE);

		$eThirdParty = new \thirdParty\ThirdParty([
			'id' => 1,
			'name' => 'La Juncha <bio>',
			'country' => new \user\Country(),
			'user' => new \user\User(),
			'cUser' => new \Collection([
				new \user\User(['id' => 1, 'firstName' => 'Alice', 'lastName' => 'Décor']),
			]),
		]);

		$eProduct = new \product\Product([
			'id' => 1,
			'name' => 'Miel <fleurs>',
			'variety' => NULL,
			'frozen' => FALSE,
			'variants' => 0,
			'unit' => new \product\Unit(),
			'cUnit' => new \Collection([
				new \product\Unit(['id' => 1, 'singular' => 'kg', 'approximate' => TRUE]),
				new \product\Unit(['id' => 2, 'singular' => 'pot', 'approximate' => FALSE]),
			]),
		]);

		$eTool = new \work\Tool([
			'id' => 1,
			'name' => 'Grelinette <large>',
			'action' => new \work\Action(),
			'cAction' => new \Collection([
				new \work\Action(['id' => 1, 'name' => 'Désherbage']),
			]),
		]);

		$cases = [
			[$eAccount, 'journalCode', '706100 - Ventes <bio>', s("Code journal")],
			[$eAccount, 'vatRate', '706100 - Ventes <bio>', s("Taux de TVA")],
			[$eThirdParty, 'country', 'La Juncha <bio>', s("Pays")],
			[$eThirdParty, 'user', 'La Juncha <bio>', s("Membre de la structure")],
			[$eProduct, 'unit', 'Miel <fleurs>', s("Unité de vente")],
			[$eTool, 'action', 'Grelinette <large>', s("Lier ce matériel à une intervention")],
		];

		foreach($cases as [$e, $property, $title, $label]) {

			$case = $e::class.'::'.$property;

			\util\UtilSetting::setQuickFieldResolver(NULL);
			$bubble = new \util\FormUi()->quick($e, $property);

			$this->setUp();
			$html = new \util\FormUi()->quick($e, $property);

			$this->assertTrue(str_contains($html, ' data-quick-own '), $case.' : la feuille');
			$this->assertEquals(1, preg_match('/<h3 [^>]*>'.preg_quote(encode($title), '/').'<\/h3>/', $html), $case.' : la tête nomme l\'élément, encodé');
			$this->assertEquals(1, preg_match('/<label for="[^"]+" class="form-control-label">'.preg_quote($label, '/').'<\/label>/', $html), $case.' : le libellé au-dessus de la liste');
			$this->assertEquals(1, preg_match_all('/<select [^>]*name="'.$property.'"/', $html), $case.' : la liste déroulante');
			$this->assertTrue(substr_count($bubble, '<option') > 1, $case.' : la bulle propose des options');
			$this->assertEquals(substr_count($bubble, '<option'), substr_count($html, '<option'), $case.' : les options de la bulle');
			$this->assertTrue(str_contains($html, 'util-keypad-submit') and str_contains($html, 'util-keypad-keys') === FALSE, $case.' : OK, sans pavé');
			$this->assertEquals($this->getPosted($bubble), $this->getPosted($html), $case.' : la feuille poste ce que la bulle postait');

		}

		// Le compte ne se nomme qu'une fois : dans la tête, plus au-dessus du taux
		$this->assertEquals(1, substr_count(new \util\FormUi()->quick($eAccount, 'vatRate'), '706100 - Ventes'), 'le compte nommé une fois');

	}

	/**
	 * Le prix d'un produit garde dans la feuille le champ du formulaire, son unité, « Remiser » et le prix remisé que
	 * le bouton ouvre, suivis du seul OK. La tête nomme le produit, le libellé du prix passe au-dessus du champ.
	 */
	public function testThePriceOfAProductKeepsItsField() {

		$eStructure = $this->getStructure(\product\Configuration::EXCLUDING);
		$eProduct = $this->getPricedProduct($eStructure);

		foreach(['privatePrice' => s("Prix particulier"), 'proPrice' => s("Prix professionnel")] as $property => $label) {

			$html = new \util\FormUi()->quick($eProduct, $property);

			$this->assertTrue(str_contains($html, ' data-quick-own '), $property.' : la feuille');
			$this->assertTrue(str_contains($html, '<h3 class="text-break">Carotte &lt;botte&gt;</h3>'), $property.' : la tête nomme le produit, encodé');
			$this->assertEquals(1, preg_match('/<label for="[^"]+" class="form-control-label">'.$label.'<\/label>/', $html), $property.' : le libellé au-dessus du champ');
			$this->assertTrue(str_contains($html, 'util-keypad-submit') and str_contains($html, 'util-keypad-key') === FALSE, $property.' : OK, sans pavé');
			$this->assertTrue(str_contains($html, 'name="'.$property.'Discount"'), $property.' : le prix remisé que « Remiser » ouvre');
			$this->assertTrue(str_contains($html, '<span data-ref="product-unit" data-unit-before=" / "> / botte</span>'), $property.' : l\'unité après la barre');

		}

		$this->resetStructure($eStructure);

	}

	/**
	 * Le prix d'un produit qui ne se vend pas à cette clientèle est désactivé : il ne s'envoie pas, et garde la bulle,
	 * comme son multiple de vente.
	 */
	public function testADisabledPriceKeepsTheBubble() {

		$eStructure = $this->getStructure(\product\Configuration::EXCLUDING);
		$eProduct = $this->getPricedProduct($eStructure);

		foreach(['privatePrice' => 'private', 'proPrice' => 'pro'] as $property => $for) {

			$eProduct[$for] = FALSE;
			$html = new \util\FormUi()->quick($eProduct, $property);
			$this->assertFalse(str_contains($html, ' data-quick-own '), $property.' : désactivé, pas de feuille');
			$this->assertTrue(str_contains($html, 'disabled="disabled"'), $property.' : la bulle, champ désactivé');
			$eProduct[$for] = TRUE;

		}

		$this->resetStructure($eStructure);

	}

	/**
	 * Sans unité, un prix se dit « € HT » ou « € TTC » seul : ni barre, ni le choix vide de la liste des unités. Le prix
	 * remisé suit la même règle.
	 */
	public function testThePriceOfAProductWithoutUnitHasNoSlash() {

		foreach([\product\Configuration::EXCLUDING, \product\Configuration::INCLUDING] as $proPriceInput) {

			$eStructure = $this->getStructure($proPriceInput);
			$eProduct = $this->getPricedProduct($eStructure);
			$eProduct['unit'] = new \product\Unit();

			foreach(['privatePrice', 'proPrice'] as $property) {

				$html = new \util\FormUi()->quick($eProduct, $property);
				$taxes = ($property === 'privatePrice') ? \product\ProductUi::getTaxes('private') : \product\ProductUi::getProTaxes($eProduct);

				$this->assertEquals(2, substr_count($html, '€ '.$taxes.'<span data-ref="product-unit" data-unit-before=" / "></span>'), $proPriceInput.' '.$property.' : le prix et le prix remisé, sans unité ni barre');
				$this->assertFalse(str_contains($html, 'Non applicable'), $proPriceInput.' '.$property.' : pas le choix vide de la liste');

			}

			$this->resetStructure($eStructure);

		}

	}

	/**
	 * Le produit du décor, avec ses prix, ouvert en modification rapide.
	 */
	private function getPricedProduct(\structure\Structure $eStructure): \product\Product {

		$eProduct = $this->getProduct($eStructure);
		$eProduct->merge([
			'privatePrice' => 3.0,
			'privatePriceInitial' => NULL,
			'privatePriceSteps' => [],
			'proPrice' => 2.5,
			'proPriceInitial' => NULL,
			'proPriceSteps' => [],
		]);
		$eProduct->setQuick(TRUE);

		return $eProduct;

	}

	/**
	 * Le texte que le serveur rend après un prix ou une quantité est celui que `Product.changeUnit()` écrit quand on
	 * choisit l'unité dans la liste : `data-unit-before` suivi du texte de l'option.
	 */
	public function testTheUnitIsTheTextThatChangeUnitWrites() {

		$eStructure = $this->getStructure(\product\Configuration::EXCLUDING);
		$eProduct = $this->getProduct($eStructure);
		$eProduct['cUnit'] = new \Collection([$eProduct['unit']]);

		$select = new \util\FormUi()->dynamicField($eProduct, 'unit');
		$this->assertEquals(1, preg_match('/<option value="1"[^>]*>([^<]*)<\/option>/', $select, $match), 'l\'option de l\'unité');
		$option = $match[1];

		foreach([TRUE, FALSE] as $price) {

			$this->assertEquals(1, preg_match('/^<span data-ref="product-unit"(?: data-unit-before="([^"]*)")?>(.*)<\/span>$/', \product\ProductUi::getUnit($eProduct, price: $price), $match), 'le texte dans son data-ref');
			$this->assertEquals(($match[1] ?? '').$option, $match[2], ($price ? 'un prix' : 'une quantité').' : ce que changeUnit() écrit');

		}

		$this->resetStructure($eStructure);

	}

	/**
	 * Une quantité sans unité n'a pas de cadre d'unité, qui resterait vide après le champ.
	 */
	public function testAQuantityWithoutUnitHasNoFrame() {

		$eStructure = $this->getStructure(\product\Configuration::EXCLUDING);
		$eProduct = $this->getProduct($eStructure);
		$form = new \util\FormUi();

		$this->assertEquals(1, substr_count(\product\ProductUi::getUnitGroup($form, $eProduct, $form->number('proPackaging', 6)), 'class="input-group-unit"'), 'avec une unité, son cadre');

		$eProduct['unit'] = new \product\Unit();
		$html = \product\ProductUi::getUnitGroup($form, $eProduct, $form->number('proPackaging', 6));

		$this->assertFalse(str_contains($html, 'input-group-unit'), 'sans unité, pas de cadre');
		$this->assertTrue(str_contains($html, 'data-ref="product-unit-group"'), 'le groupe que changeUnit() complète');

		$this->resetStructure($eStructure);

	}

	/**
	 * La consigne d'un nombre se lit sous la case du pavé, comme sous un champ de formulaire, et non dans la case, où
	 * elle se lirait comme la valeur.
	 */
	public function testTheInstructionOfANumberIsUnderTheCase() {

		$eCustomer = new \selling\Customer([
			'id' => 1,
			'discount' => 5,
		]);

		$html = new \util\FormUi()->quick($eCustomer, 'discount');

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
		$xpath = new \DOMXPath($document);

		$case = '//div[contains(concat(" ", @class, " "), " util-keypad-field-plain ")]';

		$this->assertEquals(1, $xpath->query($case)->length, 'la case du pavé');
		$this->assertEquals(0, $xpath->query($case.'//div[contains(concat(" ", @class, " "), " form-info ")]')->length, 'rien dans la case');
		$this->assertEquals(1, $xpath->query($case.'/following-sibling::div[contains(concat(" ", @class, " "), " form-info ")]')->length, 'la consigne sous la case');

	}

	/**
	 * L'aide que le describer pose après le libellé (`labelAfter`) se lit dans la feuille : celle des recherches d'un
	 * SIREN et d'un SIRET dans le libellé du champ, et le SIREN illisible d'un justificatif sous la tête qui le nomme.
	 */
	public function testTheHelpAfterTheLabelShowsInTheSheet() {

		$eThirdParty = new \thirdParty\ThirdParty([
			'id' => 1,
			'name' => 'La Juncha',
			'siren' => NULL,
			'siret' => NULL,
		]);

		foreach(['siren' => s("Commencez par saisir le numéro de SIREN"), 'siret' => s("Commencez par saisir le numéro de SIRET")] as $property => $help) {

			$html = new \util\FormUi()->quick($eThirdParty, $property);

			$this->assertEquals(1, preg_match('/<div [^>]*data-wrapper="'.$property.'"[^>]*>(.*)<\/form>/s', $html, $match), $property.' : le groupe du champ');
			$this->assertEquals(1, substr_count($match[1], $help), $property.' : l\'aide, une fois');
			$this->assertTrue(strpos($match[1], $help) < strpos($match[1], 'name="'.$property.'"'), $property.' : au-dessus du champ, sous le libellé');

		}

		$eProof = $this->getProof();
		$eProof['siren'] = '123456789';
		$eProof['vatNumber'] = NULL;

		$html = new \util\FormUi()->quick($eProof, 'siren');

		$this->assertTrue(str_contains($html, s("Le SIREN est illisible sur le justificatif. Saisissez-le si vous le connaissez.")), 'le SIREN illisible d\'un justificatif');

	}

	/**
	 * Le disponible d'une offre dont le produit n'a pas d'unité n'a pas de cadre d'unité, qui resterait vide après le
	 * champ ; avec une unité, le cadre la dit.
	 */
	public function testTheAvailableOfAnOfferWithoutUnitHasNoFrame() {

		$eOffer = new \catalog\Offer([
			'id' => 1,
			'type' => \catalog\Offer::PRIVATE,
			'packaging' => NULL,
			'available' => 5,
			'product' => new \product\Product([
				'id' => 1,
				'unit' => new \product\Unit(),
			]),
		]);

		$this->assertFalse(str_contains(new \util\FormUi()->dynamicField($eOffer, 'available'), 'input-group-unit'), 'sans unité, pas de cadre');

		$eOffer['product']['unit'] = new \product\Unit([
			'id' => 1,
			'fqn' => 'kg',
			'singular' => 'kg',
			'short' => 'kg',
			'type' => \product\Unit::DECIMAL,
		]);

		$this->assertEquals(1, substr_count(new \util\FormUi()->dynamicField($eOffer, 'available'), '<span class="input-group-unit">kg</span>'), 'avec une unité, son cadre');

	}

	/**
	 * Le describer d'une propriété ouverte. Un module ajouté sans sa ligne ici fait échouer le test.
	 */
	private function getDescriber(string $class, string $property): \PropertyDescriber {

		return match($class) {
			\account\Account::class => \account\AccountUi::p($property),
			\asset\Asset::class => \asset\AssetUi::p($property),
			\asset\Expense::class => \asset\ExpenseUi::p($property),
			\catalog\Offer::class => \catalog\OfferUi::p($property),
			\external\Document::class => \external\DocumentUi::p($property),
			\invoicing\Line::class => \invoicing\LineUi::p($property),
			\journal\JournalCode::class => \journal\JournalCodeUi::p($property),
			\journal\Operation::class => \journal\OperationUi::p($property),
			\journal\Pattern::class => \journal\PatternUi::p($property),
			\learning\Date::class => \learning\DateUi::p($property),
			\learning\DateEnrollment::class => \learning\DateEnrollmentUi::p($property),
			\map\Bed::class => \map\BedUi::p($property),
			\payment\Payment::class => \payment\PaymentUi::p($property),
			\plant\Variety::class => \plant\VarietyUi::p($property),
			\product\Product::class => \product\ProductUi::p($property),
			\product\Unit::class => \product\UnitUi::p($property),
			\proof\Proof::class => \proof\ProofUi::p($property),
			\selling\Customer::class => \selling\CustomerUi::p($property),
			\selling\Grid::class => \selling\GridUi::p($property),
			\selling\Item::class => \selling\ItemUi::p($property),
			\selling\Sale::class => \selling\SaleUi::p($property),
			\sequence\Crop::class => \sequence\CropUi::p($property),
			\sequence\Sequence::class => \sequence\SequenceUi::p($property),
			\series\Cultivation::class => \series\CultivationUi::p($property),
			\series\Series::class => \series\SeriesUi::p($property),
			\shop\Department::class => \shop\DepartmentUi::p($property),
			\thirdParty\ThirdParty::class => \thirdParty\ThirdPartyUi::p($property),
			\toolbox\CompositionSpecies::class => \toolbox\CompositionSpeciesUi::p($property),
			\website\Menu::class => \website\MenuUi::p($property),
			\website\News::class => \website\NewsUi::p($property),
			\work\Method::class => \work\MethodUi::p($property),
			\work\Supplier::class => \work\SupplierUi::p($property),
			\work\Tool::class => \work\ToolUi::p($property),
		};

	}

	/**
	 * L'élément sur lequel se lit un libellé en closure : celui d'un produit dit s'il nomme le produit ou sa variante.
	 */
	private function getElement(string $class): \Element {

		return match($class) {
			\product\Product::class => new \product\Product(['variantOf' => new \product\Product(['id' => 1])]),
			\proof\Proof::class => $this->getProof(),
			\selling\Sale::class => new \selling\Sale(['profile' => \selling\Sale::SALE]),
		};

	}

	/**
	 * La feuille poste à `doQuick` ce que la bulle postait : la même action, les mêmes champs cachés avec leurs valeurs,
	 * le champ sous le même nom.
	 */
	public function testTheSheetPostsWhatTheBubblePosted() {

		foreach(['areaTarget', 'name'] as $property) {

			\util\UtilSetting::setQuickFieldResolver(NULL);
			$bubble = $this->getPosted(new \util\FormUi()->quick($this->getSeries(), $property));

			$this->setUp();
			$sheet = $this->getPosted(new \util\FormUi()->quick($this->getSeries(), $property));

			$this->assertEquals($bubble, $sheet, $property);
			$this->assertTrue(in_array([$property, NULL], $sheet['fields'], TRUE), $property.' : le champ porte le nom de la propriété');

		}

	}

	/**
	 * L'action du formulaire, puis chaque champ qu'il poste, nom et valeur d'un champ caché, nom seul d'un champ saisi
	 */
	private function getPosted(string $html): array {

		preg_match_all('/data-ajax-form="([^"]+)"/', $html, $actions);
		preg_match_all('/<(?:input|select|textarea) [^>]*>/', $html, $inputs);

		$fields = [];

		foreach($inputs[0] as $input) {

			if(preg_match('/ name="([^"]+)"/', $input, $name) === 0) {
				continue;
			}

			if(str_contains($input, 'type="hidden"')) {
				preg_match('/ value="([^"]*)"/', $input, $value);
				$fields[] = [$name[1], $value[1]];
			} else {
				$fields[] = [$name[1], NULL];
			}

		}

		sort($fields);

		return [
			'actions' => $actions[1],
			'fields' => $fields,
		];

	}

	/**
	 * Ce que poste un formulaire d'autocomplétion, le nom tiré au hasard du champ de saisie mis à part
	 */
	private function getAutocompletePosted(string $html): array {

		return $this->getPosted(preg_replace('/autocomplete-[0-9a-f]+-label/', 'autocomplete-label', $html));

	}

	private function getSeries(): \series\Series {

		return new \series\Series([
			'id' => 1,
			'name' => 'Courgette <précoce>',
			'areaTarget' => 35,
		]);

	}

}
?>
