<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Ce que l'accueil d'une structure compte pour la vente : les factures qu'il reste à encaisser, celles
 * dont l'échéance est passée, et les brouillons encore vivants.
 *
 * Écrit après un défaut que rien n'aurait attrapé. Le critère des impayés était écrit deux fois, dans le
 * bloc et dans la ligne de file, et il excluait l'état de règlement non renseigné, qui est celui de la
 * grande majorité des factures que personne n'a encore pointées : 1 841 factures échues comptées sur le
 * parc là où le critère juste en compte 5 485 (mesuré le 2026-09-29, échéance passée au 2026-09-19). Le
 * défaut a vécu une journée sans qu'aucun test ne le voie, parce qu'aucun ne regardait cette paire.
 *
 * ⚠️ Deux façons de mesurer, et le choix n'est pas cosmétique. Le test travaille sur F1 du décor, que
 * d'autres tests et le script du décor peuvent garnir de factures et de brouillons, que les blocs
 * compteraient aussi : un attendu absolu en dépendrait. Les deux pièces qui comptent large se mesurent
 * donc en **écart** avant et après ce que le test pose, ce qui ne dépend de rien. La ligne de file,
 * elle, se mesure en **absolu**, et chaque test qui le fait commence par établir qu'elle est vide avant
 * son décor : le décor est alors seul à la remplir, ce qui éprouve du même coup la règle « aucune
 * échue, aucune ligne », et une facture échue venue d'ailleurs se nomme au lieu de fausser le compte.
 *
 * Lancement : dev/test package=selling file=Dashboard
 */
class DashboardTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	/** Structure de référence, F1 du décor, comme pour les tests d'API du dépôt. */
	const STRUCTURE = \structure\FixtureLib::F1;

	/**
	 * Le jour où le test travaille.
	 *
	 * Figé pour que les échéances et les livraisons que le test pose tombent toujours du même côté de
	 * « aujourd'hui » : un jour pris au hasard rendrait l'attendu dépendant de la date du lancement.
	 */
	private const NOW = '2026-06-15 10:00:00';
	private const TODAY = '2026-06-15';
	private const TOMORROW = '2026-06-16';

	protected \structure\Structure $eStructure;

	private Customer $eCustomer;

	protected function getTransactionModel(): \ModuleModel {
		return new InvoiceModel();
	}

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.static::STRUCTURE.' introuvable');
		}

	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

		// `build()` refuserait un nom fabriqué et demanderait un pays de facturation, deux contrôles qui
		// portent sur ce qu'un formulaire poste ; ici le client n'est qu'un porteur de factures, et aucune
		// de ses valeurs n'entre dans ce que le test mesure.
		$this->eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai accueil '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Accueil',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($this->eCustomer);

	}

	/**
	 * Une facture du décor, dans l'état exact que le test veut éprouver.
	 *
	 * ⚠️ L'écriture ne passe pas par `InvoiceLib::create()`, et ce n'est pas un raccourci : le Lib refuse
	 * `Invoice::GENERATED` par un `UnsupportedException` (`lib/Invoice.l.php:409`), une facture émise
	 * s'obtenant par la validation d'une facture confirmée, avec sa numérotation, son PDF et sa
	 * plateforme. Or `generated` est précisément l'état que le critère retient. Ce que `build()` aurait
	 * vérifié ici, ce sont des bornes de formulaire sur le montant et la date ; le décor veut des valeurs
	 * qu'il écrit lui-même, dont certaines qu'un formulaire refuserait, comme une échéance passée.
	 */
	private function createInvoice(float $price, ?string $dueDate, ?string $paymentStatus, ?float $paymentAmount = NULL, string $status = Invoice::GENERATED, string $date = self::TODAY): Invoice {

		$eInvoice = new Invoice([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'number' => 'AI-'.uniqid(),
			'profile' => Invoice::FINAL,
			'taxes' => Invoice::INCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'netPriceIncludingVat' => $price,
			'date' => $date,
			'dueDate' => $dueDate,
			'paymentStatus' => $paymentStatus,
			'paymentAmount' => $paymentAmount,
			'status' => $status
		]);

		Invoice::model()->insert($eInvoice);

		return $eInvoice;

	}

	/**
	 * Un brouillon de vente dont la livraison tombe le jour dit.
	 *
	 * Même dispense que ci-dessus, et pour la même raison : le décor veut une date de livraison passée,
	 * que le formulaire d'une vente refuse.
	 */
	private function createDraft(string $deliveredAt, string $profile = Sale::SALE): Sale {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'profile' => $profile,
			'type' => Sale::PRIVATE,
			'taxes' => Sale::EXCLUDING,
			'hasVat' => FALSE,
			'items' => 1,
			'preparationStatus' => Sale::DRAFT,
			'priceExcludingVat' => 10.00,
			'priceIncludingVat' => 10.00,
			'deliveredAt' => $deliveredAt
		]);

		Sale::model()->insert($eSale);

		return $eSale;

	}

	/** Ce qu'une pièce compte, zéro quand elle ne se montre pas : `load()` rend `NULL` et non un tableau à zéro. */
	private function count(string $name, string $key): int|float {

		$values = DashboardLib::load($name, $this->eStructure);

		return ($values === NULL) ? 0 : $values[$key];

	}

	/**
	 * Une ligne de factures du bloc des factures non réglées, par la relance qu'elle attend (`Invoice::REMINDER_NONE`
	 * pour les échues qu'aucune relance ne prend), `NULL` quand elle ne se montre pas.
	 */
	private function line(string $reminder): ?array {

		$values = DashboardLib::load('selling-unpaid', $this->eStructure);

		return ($values === NULL) ? NULL : $values['lines'][$reminder];

	}

	/** Ce qu'une ligne du bloc des factures non réglées compte, zéro quand elle ne se montre pas. */
	private function countLine(string $reminder, string $key): int|float {

		$line = $this->line($reminder);

		return ($line === NULL) ? 0 : $line[$key];

	}

	/** Combien de factures la liste rend quand on suit le bouton d'une ligne du bloc des factures non réglées. */
	private function countLineList(string $reminder): int {

		$url = $this->line($reminder)['url'];

		$this->assertEquals(\structure\StructureUi::urlSellingInvoices($this->eStructure), parse_url($url, PHP_URL_PATH), 'la ligne « '.$reminder.' » mène bien à la liste des factures');

		return $this->countUrl($url);

	}

	/**
	 * Combien de factures la liste rend quand on suit l'adresse d'une pièce.
	 *
	 * L'adresse se prend à `DashboardLib::getUrl()` et sa requête se relit par `$_GET`, comme un
	 * navigateur : c'est le seul moyen d'éprouver la forme `?awaiting`, sans signe égal, dont la page lit
	 * la seule présence (`get_exists()`). Une valeur y serait lue comme une chaîne vide, donc fausse, et
	 * le filtre ne s'appliquerait pas sans qu'aucune erreur ne le dise.
	 *
	 * ⚠️ La construction de la recherche est celle de `page/index.p.php`, route `/ferme/{id}/factures`,
	 * recopiée ici in extenso : un test ne peut pas jouer une route HTTP. Toutes les clés y sont, et pas
	 * seulement les deux qui nous intéressent, parce que `getByStructure()` passe `ids` à `explode()` sans
	 * attendre la garde `if:` et qu'une clé absente y vaut `NULL` là où `GET()` rend la chaîne vide. Une
	 * clé qui disparaîtrait de la page sans disparaître d'ici ne se verrait pas, et c'est la limite assumée
	 * de ce contrôle ; ce qu'il tient, c'est que l'adresse annoncée porte bien le filtre, et que le filtre
	 * compte ce que la pièce annonce.
	 *
	 * ⚠️ Le chemin s'éprouve autant que la requête, et séparément : une recherche montée depuis la seule
	 * requête compterait pareil quel que soit l'écran visé, donc `getUrl()` pourrait rendre la liste des
	 * ventes sans qu'une assertion bouge. Le compte ne dit que la moitié de la promesse du bouton.
	 */
	private function countList(string $name): int {

		// Le socle passe à `getUrl()` ce que `load()` a rendu, et l'adresse peut en dépendre.
		$url = ($name === '') ? '' : DashboardLib::getUrl($name, $this->eStructure, DashboardLib::load($name, $this->eStructure));

		if($name !== '') {
			$this->assertEquals(\structure\StructureUi::urlSellingInvoices($this->eStructure), parse_url($url, PHP_URL_PATH), 'la pièce « '.$name.' » mène bien à la liste des factures');
		}

		return $this->countUrl($url);

	}

	/** Combien de factures la liste rend à l'adresse donnée, lue comme `countList()` la lit. */
	private function countUrl(string $url): int {

		$getBefore = $_GET;

		parse_str((string)parse_url($url, PHP_URL_QUERY), $_GET);

		$search = new \Search([
			'invoice' => GET('invoice'),
			'ids' => GET('ids'),
			'name' => GET('name'),
			'customer' => GET('customer'),
			'date' => GET('date'),
			'from' => GET('from', fn($value) => \Filter::check('date', $value)),
			'to' => GET('to', fn($value) => \Filter::check('date', $value)),
			'reminder' => get_exists('reminder') ? GET('reminder', Invoice::REMINDERS, Invoice::REMINDER_ANY) : NULL,
			'awaiting' => get_exists('awaiting'),
			'overdue' => get_exists('overdue'),
			'status' => Invoice::GET('status', 'status'),
			'paymentStatus' => Invoice::GET('paymentStatus', 'paymentStatus')
		], GET('sort'));

		$_GET = $getBefore;

		[$cInvoice, $nInvoice] = InvoiceLib::getByStructure($this->eStructure, search: $search);

		return $nInvoice;

	}

	/**
	 * Le décor des deux filtres : une facture par cas que le critère retient et par cas qu'il écarte.
	 *
	 * Les cinq premières sont ce qui attend un règlement, échu et non échu ; les trois suivantes sont ce
	 * que la liste ne doit pas rendre, un avoir, une facture à 0,00 € et une facture confirmée que rien
	 * n'a encore émise. Sans elles, l'égalité des deux comptes se vérifierait aussi sur un filtre qui ne
	 * filtre rien.
	 */
	private function seedForLists(): void {

		$this->createInvoice(100.00, '2026-06-01', NULL);
		$this->createInvoice(200.00, '2026-06-10', Invoice::NOT_PAID);
		$this->createInvoice(300.00, '2026-06-05', Invoice::PARTIAL_PAID, 120.00);
		$this->createInvoice(400.00, '2026-06-30', Invoice::NOT_PAID);
		$this->createInvoice(500.00, '2026-07-10', NULL);

		$this->createInvoice(-150.00, '2026-06-02', Invoice::NOT_PAID);
		$this->createInvoice(0.00, '2026-06-03', NULL);
		$this->createInvoice(600.00, '2026-06-04', Invoice::NOT_PAID, NULL, Invoice::CONFIRMED);

	}

	/**
	 * « Voir les factures » mène à la liste des factures qu'il reste à encaisser, et elle en rend autant
	 * que le bloc en annonce.
	 *
	 * C'est le point 1 de la contre-recette du lot 2 : un bouton qui annonce un nombre et ouvre la liste
	 * entière demande de refaire à la main le tri que l'accueil vient de faire, et rend le nombre
	 * invérifiable. Les deux comptes se lisent en absolu et se comparent l'un à l'autre : l'égalité ne
	 * dépend donc pas de l'historique de la structure de référence.
	 */
	public function testSeeInvoicesLeadsToWhatTheBlockCounts(): void {

		$this->setClock(self::NOW);

		$this->seedForLists();

		$announced = $this->count('selling-unpaid', 'invoices');

		$this->assertEquals($announced, $this->countList('selling-unpaid'), 'la liste ouverte par « Voir les factures » rend autant de factures que le bloc en annonce');
		$this->assertTrue($this->countList('') > $announced, 'le filtre de l\'adresse écarte des factures : sans lui la liste en rend davantage');

	}

	/**
	 * « Relancer » mène à la liste des factures qui attendent leur 1<sup>re</sup> relance, et elle en rend
	 * autant que la ligne de file en annonce.
	 *
	 * Même point de contre-recette, et le filtre est ici plus étroit : les factures échues que rien n'a
	 * réglé, au critère de `InvoiceLib::applyReminder()`. La paire des deux tests dit donc aussi que les
	 * deux boutons ne mènent pas au même endroit, ce qui était le défaut relevé à l'écran.
	 */
	public function testRemindLeadsToWhatTheQueueLineCounts(): void {

		$this->setClock(self::NOW);

		// Seule assertion du fichier à attendre un nombre absolu, donc la seule qui exige de poser que la
		// structure part sans facture échue : son voisin de « Voir les factures » compare deux comptes
		// l'un à l'autre et se passe de cette précondition.
		$this->assertEquals(NULL, $this->line(Invoice::REMINDER_FIRST), 'aucune facture échue avant le décor');

		$this->seedForLists();

		$announced = $this->countLine(Invoice::REMINDER_FIRST, 'invoices');

		$this->assertEquals(2, $announced, 'les deux factures échues du décor que rien n\'a réglé, la troisième étant réglée en partie');
		$this->assertEquals($announced, $this->countLineList(Invoice::REMINDER_FIRST), 'la liste ouverte par « Relancer » rend autant de factures que la ligne de file en annonce');
		$this->assertTrue($this->countList('selling-unpaid') > $announced, 'les deux boutons ne mènent pas à la même liste');

	}

	/**
	 * Une facture émise il y a plus de `UNPAID_MONTHS` mois n'entre ni dans ce qui reste à encaisser, ni
	 * dans aucune ligne de file, et le bouton du bloc mène aux seules factures qu'il compte (L76).
	 *
	 * Le décor est une facture impayée émise il y a treize mois et une émise il y a deux mois, toutes
	 * deux échues. Elles se mesurent en écart, comme les autres pièces larges. Sans la borne du bloc, le
	 * montant prend 150 € ; sans celle de son adresse, la liste rend au moins une facture de plus que le bloc.
	 */
	public function testAnInvoiceOlderThanAYearIsLeftOut(): void {

		$this->setClock(self::NOW);

		$keys = ['invoices', 'amount'];

		$before = array_combine($keys, array_map(fn(string $key) => $this->count('selling-unpaid', $key), $keys));
		$reminderBefore = $this->countLine(Invoice::REMINDER_FIRST, 'invoices');
		$overdueBefore = $this->countLine(Invoice::REMINDER_NONE, 'invoices');

		$this->createInvoice(130.00, '2025-06-15', Invoice::NOT_PAID, date: '2025-05-15');
		$this->createInvoice(20.00, '2026-05-15', NULL, date: '2026-04-15');

		$after = DashboardLib::load('selling-unpaid', $this->eStructure);

		$this->assertEquals(1, $after['invoices'] - $before['invoices'], 'seule la facture de deux mois compte parmi celles à encaisser');
		$this->assertEquals(20.00, round($after['amount'] - $before['amount'], 2), 'et seul son reste dû entre dans le montant');
		$this->assertEquals($after['invoices'], $this->countList('selling-unpaid'), 'le bouton du bloc mène à autant de factures qu\'il en compte');
		$this->assertEquals(1, $this->countLine(Invoice::REMINDER_FIRST, 'invoices') - $reminderBefore, 'la ligne de file ne relance que la facture de deux mois');
		$this->assertEquals($overdueBefore, $this->countLine(Invoice::REMINDER_NONE, 'invoices'), 'et la ligne des échues à régler ne prend pas celle de treize mois');

	}

	/**
	 * Une facture échue qu'aucune relance ne prend a sa propre ligne de « À faire » (L70) : une facture
	 * payée en partie, que la relance écarte puisqu'elle annonce le montant entier, et une facture déjà
	 * relancée quand la structure n'a pas de délai de deuxième relance. Une facture qui attend sa
	 * relance n'y est pas, elle est sur la sienne, et le montant ne se dit qu'une fois.
	 *
	 * Sans le `NOT EXISTS` de `InvoiceLib::applyUnreminded()`, la facture impayée entre dans la ligne et
	 * la première assertion de compte passe au rouge.
	 */
	public function testInvoicesLeftByRemindersHaveTheirOwnLine(): void {

		$this->setClock(self::NOW);

		// Le réglage s'écrit par `updateProperty()`, qui oublie aussi la configuration que le Lib garde en
		// mémoire : le `rollBack()` de fin de test ne touche que la base, et sans le `finally` la valeur du
		// test survivrait en mémoire aux tests suivants.
		$secondDaysInitial = $this->eStructure->conf(Configuration::class)['invoiceSecondReminderDays'];

		try {

			ConfigurationLib::updateProperty($this->eStructure, 'invoiceSecondReminderDays', NULL);

			$overdueBefore = $this->countLine(Invoice::REMINDER_NONE, 'invoices');
			$amountBefore = $this->countLine(Invoice::REMINDER_NONE, 'amount');
			$reminderBefore = $this->countLine(Invoice::REMINDER_FIRST, 'amount');

			$this->createInvoice(40.00, '2026-05-15', Invoice::NOT_PAID, date: '2026-04-15');
			$this->createInvoice(30.00, '2026-05-15', Invoice::PARTIAL_PAID, paymentAmount: 10.00, date: '2026-04-15');

			// Même dispense que `createInvoice()` : seule compte la date de relance, et `InvoiceLib::reminder()`
			// enverrait un e-mail que le test ne veut pas.
			$eInvoiceReminded = $this->createInvoice(80.00, '2026-05-30', NULL, date: '2026-04-30');
			$eInvoiceReminded['remindedAt'] = '2026-06-01';
			Invoice::model()->update($eInvoiceReminded, $eInvoiceReminded->extracts(['remindedAt']));

			$this->assertEquals(40.00, round($this->countLine(Invoice::REMINDER_FIRST, 'amount') - $reminderBefore, 2), 'la facture impayée est sur la ligne de relance');
			$this->assertEquals(2, $this->countLine(Invoice::REMINDER_NONE, 'invoices') - $overdueBefore, 'la facture payée en partie et la facture relancée sont sur la ligne des échues à régler');
			$this->assertEquals(100.00, round($this->countLine(Invoice::REMINDER_NONE, 'amount') - $amountBefore, 2), 'pour leur reste dû, 20 € et 80 €');
			$this->assertEquals($this->countLine(Invoice::REMINDER_NONE, 'invoices'), $this->countLineList(Invoice::REMINDER_NONE), 'la liste rend autant de factures que la ligne en annonce');

			// Le délai réglé rend la facture relancée à la file de deuxième relance.
			ConfigurationLib::updateProperty($this->eStructure, 'invoiceSecondReminderDays', 7);

			$this->assertEquals(1, $this->countLine(Invoice::REMINDER_NONE, 'invoices') - $overdueBefore, 'avec un délai de deuxième relance passé, la facture relancée quitte la ligne');

		} finally {
			ConfigurationLib::updateProperty($this->eStructure, 'invoiceSecondReminderDays', $secondDaysInitial);
		}

	}

	/**
	 * La ligne des échues à régler compte celles de ses factures qui ont reçu leur deuxième relance : la liste les
	 * teinte du danger (`InvoiceUi::getLateTone()`), et l'accueil teinte la ligne de la même façon. Une facture relancée
	 * une seule fois n'y compte pas.
	 */
	public function testTheOverdueLineCountsItsSecondReminders(): void {

		$this->setClock(self::NOW);

		// Sans délai réglé, une facture relancée reste sur la ligne des échues à régler, deux fois relancée comprise.
		$secondDaysInitial = $this->eStructure->conf(Configuration::class)['invoiceSecondReminderDays'];

		try {

			ConfigurationLib::updateProperty($this->eStructure, 'invoiceSecondReminderDays', NULL);

			$invoicesBefore = $this->countLine(Invoice::REMINDER_NONE, 'invoices');
			$secondBefore = $this->countLine(Invoice::REMINDER_NONE, 'secondReminded');

			// Même dispense que `testInvoicesLeftByRemindersHaveTheirOwnLine()` : seules comptent les dates de relance.
			foreach([NULL, '2026-06-08'] as $secondRemindedAt) {
				$eInvoice = $this->createInvoice(80.00, '2026-05-30', NULL, date: '2026-04-30');
				$eInvoice['remindedAt'] = '2026-06-01';
				$eInvoice['secondRemindedAt'] = $secondRemindedAt;
				Invoice::model()->update($eInvoice, $eInvoice->extracts(['remindedAt', 'secondRemindedAt']));
			}

			$this->assertEquals(2, $this->countLine(Invoice::REMINDER_NONE, 'invoices') - $invoicesBefore, 'les deux factures relancées sont sur la ligne des échues à régler');
			$this->assertEquals(1, $this->countLine(Invoice::REMINDER_NONE, 'secondReminded') - $secondBefore, 'seule celle qui a reçu sa deuxième relance teinte la ligne du danger');
			$this->assertEquals(0, $this->countLine(Invoice::REMINDER_FIRST, 'secondReminded'), 'la ligne de première relance n\'en porte jamais');

		} finally {
			ConfigurationLib::updateProperty($this->eStructure, 'invoiceSecondReminderDays', $secondDaysInitial);
		}

	}

	/**
	 * Sans facture qu'aucune relance ne prend, la ligne n'existe pas : rien à régler à la main n'est pas
	 * une information.
	 *
	 * L'horloge est posée en 2030, où toute facture que la structure porterait déjà a plus d'un an, donc
	 * hors de la borne des lignes de file.
	 */
	public function testNoInvoiceLeftByRemindersMeansNoLine(): void {

		$this->setClock('2030-06-15 10:00:00');

		$this->createInvoice(50.00, '2030-06-01', Invoice::NOT_PAID, date: '2030-05-15');

		$this->assertEquals(NULL, $this->line(Invoice::REMINDER_NONE), 'une facture qui attend sa relance ne fait pas de ligne des échues à régler');

	}

	/**
	 * Une structure qui n'a plus que des factures de plus d'un an n'a plus de bloc : rien de ce qu'il
	 * compte ne reste à encaisser, et le socle ne pose jamais de tuile à zéro.
	 *
	 * L'horloge est posée en 2030, où toute facture que la structure porterait déjà a plus d'un an : le
	 * décor n'en ajoute qu'une, de treize mois.
	 */
	public function testOnlyOlderInvoicesHideTheBlock(): void {

		$this->setClock('2030-06-15 10:00:00');

		$this->createInvoice(130.00, '2029-06-15', Invoice::NOT_PAID, date: '2029-05-15');

		$this->assertEquals(NULL, DashboardLib::load('selling-unpaid', $this->eStructure), 'la facture de treize mois ne fait pas paraître le bloc');

	}

	/**
	 * Le menu du bloc change la période (L147) : sur vingt-quatre mois, la facture de treize mois compte
	 * et fait paraître le bloc ; sur trois, le bloc reste avec son zéro, pour garder le menu qui ramène à
	 * la période d'avant ; une période que le menu ne propose pas revient aux douze mois.
	 *
	 * L'horloge est posée en 2030, comme pour `testOnlyOlderInvoicesHideTheBlock()`.
	 */
	public function testThePeriodMenuChangesWhatIsCounted(): void {

		$this->setClock('2030-06-15 10:00:00');

		$this->createInvoice(130.00, '2029-06-15', Invoice::NOT_PAID, date: '2029-05-15');

		$wide = DashboardLib::load('selling-unpaid', $this->eStructure, '24');

		$this->assertEquals([24, 1, 130.00], [$wide['months'], $wide['invoices'], round($wide['amount'], 2)], 'la facture de treize mois compte sur vingt-quatre');
		$this->assertEquals($wide['invoices'], $this->countUrl(DashboardLib::getUrl('selling-unpaid', $this->eStructure, $wide)), 'le bouton du bloc mène aux factures de la période choisie');

		$narrow = DashboardLib::load('selling-unpaid', $this->eStructure, '3');

		$this->assertEquals([3, 0], [$narrow['months'], $narrow['invoices']], 'sur trois mois, le bloc reste avec son zéro');
		$this->assertEquals(NULL, DashboardLib::load('selling-unpaid', $this->eStructure, '7'), 'une période hors du menu revient aux douze mois, où rien ne reste dû');

	}

	/**
	 * Les six états de règlement, et les deux statuts de facture, passés un par un.
	 *
	 * L'inclusion ne prouve que la moitié du critère : ce qui doit sortir en sort, et une facture perdue
	 * ou trop payée n'attend plus rien.
	 */
	public function testTheCriterionCountsWhatAwaitsCollection(): void {

		$this->setClock(self::NOW);

		$cases = [
			['sans aucun règlement enregistré', NULL, Invoice::GENERATED, 1],
			['non payée', Invoice::NOT_PAID, Invoice::GENERATED, 1],
			['payée en partie', Invoice::PARTIAL_PAID, Invoice::GENERATED, 1],
			['payée', Invoice::PAID, Invoice::GENERATED, 0],
			['déclarée perdue', Invoice::NEVER_PAID, Invoice::GENERATED, 0],
			['trop payée', Invoice::OVERPAID, Invoice::GENERATED, 0],
			// Un prélèvement échoué reste à encaisser, comme sur la liste des factures (`InvoiceLib::applyAwaitingPayment()`).
			['dont le règlement a échoué', Invoice::FAILED, Invoice::GENERATED, 1],
			['confirmée et pas encore émise', Invoice::NOT_PAID, Invoice::CONFIRMED, 0]
		];

		foreach($cases as [$label, $paymentStatus, $status, $expected]) {

			$before = $this->count('selling-unpaid', 'invoices');

			$this->createInvoice(100.00, '2026-06-01', $paymentStatus, ($paymentStatus === Invoice::PARTIAL_PAID) ? 40.00 : NULL, $status);

			$after = $this->count('selling-unpaid', 'invoices');

			$this->assertEquals($expected, $after - $before, 'une facture '.$label.' : '.$expected.' de plus au bloc des impayés');

		}

	}

	/**
	 * Une facture payée à moitié pèse ce qui reste à encaisser, et non ce qui a été facturé.
	 *
	 * C'est la moitié du geste qui manquait quand `partial-paid` est entré dans le critère : l'accueil de
	 * la structure de référence annonçait 624,80 € sur deux factures dont il ne restait dû que 147,51 €.
	 */
	public function testAPartlyPaidInvoiceWeighsWhatRemains(): void {

		$this->setClock(self::NOW);

		$before = $this->count('selling-unpaid', 'amount');

		$this->createInvoice(100.00, '2026-06-01', Invoice::PARTIAL_PAID, 60.00);

		$after = $this->count('selling-unpaid', 'amount');

		$this->assertEquals(40.00, round($after - $before, 2), 'une facture de 100 € payée 60 € pèse 40 € au bloc des impayés');

	}

	/**
	 * Un avoir échu et jamais réglé ne se compte ni ne se somme.
	 *
	 * Il porte le même état de règlement qu'une facture qu'on attend, et son montant est négatif : compté,
	 * il retranche du total ce que la structure doit rembourser, jusqu'à annoncer une somme négative à
	 * encaisser. Le test le sème à un montant qui dépasse le reste du décor, pour que l'oubli se voie sur
	 * les deux pièces et pas seulement sur le compte.
	 */
	public function testACreditNoteIsNotSomethingToCollect(): void {

		$this->setClock(self::NOW);

		$invoicesBefore = $this->count('selling-unpaid', 'invoices');
		$amountBefore = round($this->count('selling-unpaid', 'amount'), 2);

		$this->createInvoice(-500.00, '2026-06-01', Invoice::NOT_PAID);

		$this->assertEquals($invoicesBefore, $this->count('selling-unpaid', 'invoices'), 'un avoir échu ne compte pas parmi les factures à encaisser');
		$this->assertEquals($amountBefore, round($this->count('selling-unpaid', 'amount'), 2), 'et il ne retranche rien du montant restant à encaisser');
		$this->assertEquals(NULL, $this->line(Invoice::REMINDER_FIRST), 'un avoir ne fait pas de ligne de file des échues');

	}

	/**
	 * Une facture à 0,00 € n'attend aucun geste.
	 *
	 * Elle porte le même état de règlement qu'une facture qu'on attend et son échéance est passée, donc
	 * seul son montant la distingue. Comptée, elle ferait une ligne de plus sans un centime de plus, et
	 * un bouton qui annonce un nombre mènerait à une liste dont une ligne ne demande rien. C'est le
	 * second témoin d'exclusion que le décor de recette sème (`page/configure/lot2Recette.p.php`,
	 * structure « factures seules »), éprouvé ici pour ne pas dépendre de la base de dev.
	 */
	public function testAnInvoiceWorthNothingIsNotSomethingToCollect(): void {

		$this->setClock(self::NOW);

		$invoicesBefore = $this->count('selling-unpaid', 'invoices');

		$this->createInvoice(0.00, '2026-06-01', Invoice::NOT_PAID);

		$this->assertEquals($invoicesBefore, $this->count('selling-unpaid', 'invoices'), 'une facture à 0,00 € ne compte pas parmi les factures à encaisser');
		$this->assertEquals(NULL, $this->line(Invoice::REMINDER_FIRST), 'et elle ne fait pas de ligne de file des échues');

	}

	/**
	 * La ligne de file porte l'échéance de la plus ancienne facture échue, et c'est elle qui la range.
	 *
	 * `dueAt` rendait `NULL` alors que la requête calculait déjà ce minimum, et le socle range une ligne
	 * sans échéance en dernier : une facture échue depuis trois mois passait donc derrière des commandes à
	 * préparer pour la semaine suivante.
	 */
	public function testTheQueueLineCarriesTheOldestDueDate(): void {

		$this->setClock(self::NOW);

		$this->assertEquals(NULL, $this->line(Invoice::REMINDER_FIRST), 'aucune facture échue, aucune ligne de file');

		$this->createInvoice(120.00, '2026-06-10', Invoice::NOT_PAID);
		$this->createInvoice(80.00, '2026-05-30', NULL);

		$line = $this->line(Invoice::REMINDER_FIRST);

		$this->assertEquals(2, $line['invoices'], 'les deux factures échues du décor');
		$this->assertEquals(200.00, round($line['amount'], 2), 'leur reste dû');
		$this->assertEquals('2026-05-30', $line['dueAt'], 'la ligne porte la plus ancienne échéance');
		$this->assertEquals(16, $line['waitingDays'], 'seize jours depuis le 30 mai');

	}

	/**
	 * Chaque ligne de file compte sa relance et rien d'autre : une facture déjà relancée quitte la ligne
	 * de la 1<sup>re</sup> et n'entre dans celle de la 2<sup>e</sup> qu'au délai que la structure a réglé.
	 * Chaque ligne mène à autant de factures qu'elle en annonce.
	 *
	 * Le délai se pose sur la configuration mémoïsée par `ConfigurationLib::getByStructure()`, celle que
	 * les lignes lisent, et se remet en sortie quelle que soit l'issue.
	 */
	public function testEachQueueLineCountsItsReminder(): void {

		$this->setClock(self::NOW);

		$this->assertEquals(NULL, $this->line(Invoice::REMINDER_FIRST), 'aucune facture pour une 1re relance avant le décor');
		$this->assertEquals(NULL, $this->line(Invoice::REMINDER_SECOND), 'ni pour une 2e');

		$eConfiguration = $this->eStructure->conf(Configuration::class);
		$secondDaysInitial = $eConfiguration['invoiceSecondReminderDays'];

		try {

			$this->createInvoice(120.00, '2026-06-10', Invoice::NOT_PAID);

			// La relance du décor s'écrit sur la facture que le test vient de poser, et `InvoiceLib::reminder()`
			// enverrait un e-mail que le test ne veut pas : seule compte ici la date qu'il laisse.
			$eInvoiceReminded = $this->createInvoice(80.00, '2026-05-30', NULL);
			$eInvoiceReminded['remindedAt'] = '2026-06-01';
			Invoice::model()->update($eInvoiceReminded, $eInvoiceReminded->extracts(['remindedAt']));

			$eConfiguration['invoiceSecondReminderDays'] = NULL;

			$line = $this->line(Invoice::REMINDER_FIRST);

			$this->assertEquals(1, $line['invoices'], 'la facture relancée sort de la ligne de 1re relance');
			$this->assertEquals(120.00, round($line['amount'], 2), 'qui ne garde que le reste dû de l\'autre');
			$this->assertEquals($line['invoices'], $this->countLineList(Invoice::REMINDER_FIRST), 'la liste rend autant de factures que la ligne en annonce');
			$this->assertEquals(NULL, $this->line(Invoice::REMINDER_SECOND), 'sans délai réglé, aucune ligne de 2e relance');

			$eConfiguration['invoiceSecondReminderDays'] = 30;

			$this->assertEquals(NULL, $this->line(Invoice::REMINDER_SECOND), 'relancée il y a quatorze jours, elle n\'attend pas une 2e relance à trente');

			$eConfiguration['invoiceSecondReminderDays'] = 14;

			$line = $this->line(Invoice::REMINDER_SECOND);

			$this->assertEquals(1, $line['invoices'], 'au bout de quatorze jours, elle entre dans la ligne de 2e relance');
			$this->assertEquals(80.00, round($line['amount'], 2), 'avec son reste dû');
			$this->assertEquals('2026-05-30', $line['dueAt'], 'et sa propre échéance');
			$this->assertEquals($line['invoices'], $this->countLineList(Invoice::REMINDER_SECOND), 'et la liste suit');
			$this->assertEquals(1, $this->countLine(Invoice::REMINDER_FIRST, 'invoices'), 'la ligne de 1re relance n\'a pas bougé');

		} finally {
			ConfigurationLib::updateProperty($this->eStructure, 'invoiceSecondReminderDays', $secondDaysInitial);
		}

	}

	/**
	 * Une échéance qui n'est pas venue n'attend aucun geste : la facture reste à encaisser et n'entre pas
	 * dans la file.
	 *
	 * C'est la paire qui sépare les deux pièces. Le bloc dit ce qui reste à encaisser, la ligne de file ne
	 * dit que ce sur quoi une relance se justifie.
	 */
	public function testAnInvoiceNotYetDueStaysOutOfTheQueue(): void {

		$this->setClock(self::NOW);

		$invoicesBefore = $this->count('selling-unpaid', 'invoices');
		$overdueBefore = $this->countLine(Invoice::REMINDER_NONE, 'invoices');

		$this->createInvoice(50.00, '2026-06-20', Invoice::NOT_PAID);

		$this->assertEquals(NULL, $this->line(Invoice::REMINDER_FIRST), 'une facture à échoir ne fait pas de ligne de file');
		$this->assertEquals($invoicesBefore + 1, $this->count('selling-unpaid', 'invoices'), 'elle reste comptée par le bloc des impayés');
		$this->assertEquals($overdueBefore, $this->countLine(Invoice::REMINDER_NONE, 'invoices'), 'ni comme échue à régler');

	}

	/**
	 * La borne des brouillons est à trente jours de livraison, et la paire le prouve : un brouillon d'hier
	 * compte, un brouillon d'avant-hier-le-mois-dernier ne compte plus.
	 *
	 * La borne est une règle d'écran (`plan.md` §5.4) : un brouillon de trois ans est un déchet, et
	 * l'accueil n'est pas l'endroit où on trie les déchets.
	 */
	public function testADraftCountsUntilThirtyDays(): void {

		$this->setClock(self::NOW);

		$before = $this->count('selling-drafts', 'sales');

		$this->createDraft('2026-05-17');

		$this->assertEquals($before + 1, $this->count('selling-drafts', 'sales'), 'un brouillon livrable il y a 29 jours compte encore');

		$this->createDraft('2026-05-15');

		$this->assertEquals($before + 1, $this->count('selling-drafts', 'sales'), 'un brouillon livrable il y a 31 jours ne compte plus');

	}

	/** Une part de marché est déjà comptée par sa vente de marché : la compter aussi annoncerait un brouillon par client. */
	public function testAMarketShareIsNotADraftOfItsOwn(): void {

		$this->setClock(self::NOW);

		$before = $this->count('selling-drafts', 'sales');

		$this->createDraft(self::TODAY, Sale::SALE_MARKET);

		$this->assertEquals($before, $this->count('selling-drafts', 'sales'), 'une part de marché en brouillon ne compte pas');

	}


	/**
	 * Un client du décor, nommé pour pouvoir être cité par une assertion.
	 *
	 * Le nom et non l'identifiant : c'est lui que la carte montre, et un auto-incrément ne désigne pas la
	 * même ligne d'un lancement à l'autre.
	 *
	 * Même dispense de `build()` que pour `setUp()`, et pour la même raison : le formulaire demanderait un
	 * pays de facturation et refuserait un nom fabriqué, deux contrôles dont aucune valeur n'entre dans ce
	 * que le test mesure.
	 */
	private function createCustomer(string $name): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'name' => $name,
			'firstName' => 'Ai',
			'lastName' => $name,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($eCustomer);

		return $eCustomer;

	}

	/**
	 * Une commande à livrer aujourd'hui, au montant dit, saisie le jour de sa livraison sauf `$createdAt` : une
	 * vente saisie après coup n'est jamais en retard (`SaleLib::applyLateDelivery()`).
	 *
	 * Dispense : `build()` vérifierait ce qu'un formulaire de vente poste, et le décor veut des montants
	 * choisis au centime pour placer une égalité à un rang précis du classement.
	 */
	/**
	 * La fenêtre du jour même est une recherche comme une autre (L192b) : la page ne lui ajoute ni la
	 * bande des prochains jours ni l'écran de démarrage, qu'elle réserve à la liste sans recherche,
	 * alors que `Search::empty()` tient le zéro pour vide.
	 */
	public function testTheSameDayWindowIsASearch(): void {

		$searched = [
			'aucune' => $this->getSalesSearched([])->searched,
			'0' => $this->getSalesSearched(['coming' => '0'])->searched,
			'7' => $this->getSalesSearched(['coming' => '7'])->searched,
		];

		$this->assertEquals(['aucune' => FALSE, '0' => TRUE, '7' => TRUE], $searched, 'la page ne tient pas la fenêtre du jour même pour une recherche, comme celle de sept jours');

	}

	/**
	 * Ce que la liste des ventes prépare pour sa vue, par la page elle-même, ouverte par l'administrateur
	 * du décor (modèle : `external/test/Import.t.php`).
	 */
	private function getSalesSearched(array $get): \stdClass {

		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.f1.admin@example.org')
			->get());

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		// StructureLib::load() lit la structure dans REQUEST('id'), que le routeur tire de l'adresse
		$request = ['id' => (string)$this->eStructure['id']] + $get;
		[$_GET, $_REQUEST] = [$request, $request];

		try {
			$data = new \stdClass();
			$data->eUserOnline = \user\ConnectionLib::getOnline();
			\Page::execute([['selling/index', '/ferme/{id}/ventes', [], NULL]], $data);
		} catch(\ViewAction $action) {
			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline(new \user\User());
		}

		throw new \Exception('la liste des ventes n\'a pas rendu sa vue');

	}

	private function createDelivery(Customer $eCustomer, float $price, string $deliveredAt = self::TODAY, string $preparationStatus = Sale::CONFIRMED, \structure\Structure $eStructure = new \structure\Structure(), ?string $createdAt = NULL): Sale {

		$eSale = new Sale([
			'structure' => $eStructure->empty() ? $this->eStructure : $eStructure,
			'customer' => $eCustomer,
			'profile' => Sale::SALE,
			'type' => Sale::PRIVATE,
			'taxes' => Sale::EXCLUDING,
			'hasVat' => FALSE,
			'items' => 1,
			'preparationStatus' => $preparationStatus,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'deliveredAt' => $deliveredAt,
			'createdAt' => $createdAt ?? $deliveredAt.' 08:00:00'
		]);

		Sale::model()->insert($eSale);

		return $eSale;

	}

	/**
	 * Toutes les commandes du jour, dans l'ordre que la carte promet, recalculé hors de sa requête.
	 *
	 * Sans plafond, et trié en PHP : c'est ce qui permet de comparer la liste montrée à un ordre que la
	 * requête n'a pas produit. Les filtres sont ceux de `DashboardLib::getDeliverySales()`, recopiés comme
	 * `countList()` recopie la recherche de la page, pour la même raison et avec la même limite assumée.
	 */
	private function getOrderedDeliveries(string $day): array {

		$cSale = Sale::model()
			->select([
				'id',
				'turnover' => new \Sql('COALESCE(priceExcludingVat, 0)', 'float'),
				'customer' => ['name']
			])
			->whereStructure($this->eStructure)
			->whereDeliveredAt($day)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::SELLING, Sale::PREPARED])
			->whereProfile(Sale::SALE)
			->getCollection();

		$sales = [];

		foreach($cSale as $eSale) {
			$sales[] = ['id' => $eSale['id'], 'turnover' => $eSale['turnover'], 'customer' => $eSale['customer']['name']];
		}

		usort($sales, fn(array $first, array $second) => [$second['turnover'], $second['id']] <=> [$first['turnover'], $first['id']]);

		return $sales;

	}

	/**
	 * À montant égal de part et d'autre de la coupe, c'est la commande au plus haut identifiant qui est
	 * montrée, et la liste montrée ne dépend pas du plafond.
	 *
	 * ⚠️ Le décor porte une **égalité à cheval sur la coupe**, et c'est la seule forme qui éprouve quelque
	 * chose : sur des montants deux à deux distincts, la liste est la même avec et sans clé de départage,
	 * puisqu'aucun choix n'est à faire. Deux commandes portent donc le même montant, aux deux rangs qui
	 * encadrent le plafond, et deux clients distincts les portent pour que l'échec les nomme.
	 *
	 * ⚠️ `MAX_SALES` ne se fait pas varier depuis un test : c'est une constante, et la lecture qu'elle
	 * borne est privée. Ce qui est éprouvé à sa place est la propriété qui rend le plafond indifférent. La
	 * liste montrée est le début de l'ordre **total** « montant décroissant, puis identifiant décroissant »
	 * que le test recalcule lui-même sur toutes les commandes du jour, et le début d'un ordre total est le
	 * même où qu'on le coupe. La comparaison ne cite donc pas la constante : elle coupe l'ordre recalculé à
	 * la longueur de ce que la carte a rendu. Sans la clé, le classement n'est plus total, et c'est la
	 * taille de la file du `LIMIT`, donc la constante, qui choisit parmi les ex æquo.
	 *
	 * Le jour est le lendemain de l'horloge, désigné à la carte comme le ferait un rang des autres jours : aujourd'hui,
	 * ses commandes confirmées sont dites par la ligne « à préparer » et la carte ne le montre pas. Le classement est recalculé sur toutes les
	 * commandes du jour et non sur les seules que le test pose : une livraison venue d'ailleurs y entre
	 * des deux côtés de la comparaison.
	 */
	public function testTheTieBreakDecidesWhichOrdersShow(): void {

		$this->setClock(self::NOW);

		$this->createDelivery($this->createCustomer('Ai livraison 500'), 500.00, self::TOMORROW);
		$this->createDelivery($this->createCustomer('Ai livraison 400'), 400.00, self::TOMORROW);
		$this->createDelivery($this->createCustomer('Ai livraison 300'), 300.00, self::TOMORROW);
		$this->createDelivery($this->createCustomer('Ai livraison 200'), 200.00, self::TOMORROW);
		$this->createDelivery($this->createCustomer('Ai livraison 100'), 100.00, self::TOMORROW);
		$this->createDelivery($this->createCustomer('Ai jumelle inscrite en premier'), 50.00, self::TOMORROW);
		$this->createDelivery($this->createCustomer('Ai jumelle inscrite en second'), 50.00, self::TOMORROW);
		$this->createDelivery($this->createCustomer('Ai livraison 10'), 10.00, self::TOMORROW);

		$ordered = $this->getOrderedDeliveries(self::TOMORROW);
		$shown = DashboardLib::load('selling-deliveries', $this->eStructure, self::TOMORROW)['sales'];
		$last = count($shown) - 1;

		$this->assertTrue(count($shown) < count($ordered), 'le décor dépasse le plafond, donc la coupe a bien lieu');
		$this->assertEquals(count($ordered), count(array_unique(array_column($ordered, 'customer'))), 'chaque commande du jour porte un client à elle, donc les comparaisons qui suivent désignent bien des lignes');
		$this->assertEquals($shown[$last]['turnover'], $ordered[count($shown)]['turnover'], 'le décor porte une égalité de montant à cheval sur la coupe, sans quoi le départage n\'aurait rien à départager');

		$this->assertEquals('Ai jumelle inscrite en second', $shown[$last]['customer'], 'à montant égal de part et d\'autre de la coupe, la commande montrée est celle du plus haut identifiant, donc celle du client inscrit en second');
		$this->assertEquals('Ai jumelle inscrite en premier', $ordered[count($shown)]['customer'], 'et c\'est celle du client inscrit en premier qui part dans le reste');

		$this->assertEquals(array_column(array_slice($ordered, 0, count($shown)), 'customer'), array_column($shown, 'customer'), 'les commandes montrées sont le début de l\'ordre « montant décroissant puis identifiant décroissant », donc la même liste quel que soit le plafond');

	}

	/**
	 * Le montant des autres commandes tombe au centime (L158). Il se calcule par différence, le total du
	 * jour moins les commandes montrées, et la différence de flottants laisse un reste que l'écran
	 * écrivait « 8,2000 € HT ».
	 *
	 * ⚠️ Les montants du décor sont choisis pour laisser ce reste, et un reste que l'écran voit : 5193,11
	 * moins 5184,91 rend 8,199999999999818, que `TextUi::money()` écrit « 8,2000 ». Sur un petit total, le
	 * reste se perd dans la conversion en chaîne et l'écran écrit « 8,20 » sans l'arrondi.
	 */
	public function testOthersTurnoverFallsOnTheCent(): void {

		$this->setClock(self::NOW);

		foreach([2000.00, 1500.00, 1000.00, 400.00, 264.91, 20.00, 8.20] as $price) {
			$this->createDelivery($this->createCustomer('Ai reste '.$price), $price, self::TOMORROW);
		}

		$ordered = $this->getOrderedDeliveries(self::TOMORROW);

		$this->assertEquals([2000.00, 1500.00, 1000.00, 400.00, 264.91, 20.00, 8.20], array_column($ordered, 'turnover'), 'le jour ne porte que les commandes du décor, donc le reste est celui que le décor a choisi');

		$values = DashboardLib::load('selling-deliveries', $this->eStructure, self::TOMORROW);

		$this->assertEquals(1, $values['others'], 'le plafond laisse une commande hors de la carte');
		$this->assertEquals(8.2, $values['othersTurnover'], 'le montant des autres commandes vaut 8,20 au centime, sans reste de la différence');

	}

	/**
	 * Aujourd'hui a sa ligne dans la file, au-dessus de celle des jours suivants (L153) : les deux se
	 * partagent les commandes sans se recouvrir, et la carte des livraisons garde le jour. Quand tout est
	 * préparé, la ligne du jour se tait et celle des jours suivants ne bouge pas.
	 */
	public function testTodayHasItsOwnLine(): void {

		$this->setClock(self::NOW);

		$this->createDelivery($this->createCustomer('Ai du jour'), 30.00);
		$this->createDelivery($this->createCustomer('Ai du jour aussi'), 15.00);
		$this->createDelivery($this->createCustomer('Ai du lendemain'), 20.00, self::TOMORROW);

		$values = DashboardLib::load('selling-preparing-today', $this->eStructure);

		$this->assertEquals([self::TODAY, self::TODAY, 2, 45.0], [$values['day'], $values['dueAt'], $values['sales'], $values['turnover']], 'la ligne du jour compte les deux commandes du jour, à l\'échéance du jour');

		$values = DashboardLib::load('selling-preparing', $this->eStructure);

		$this->assertEquals([self::TOMORROW, 1, 20.0], [$values['day'], $values['sales'], $values['turnover']], 'la ligne suivante part du lendemain et ne redit pas le jour');

		$this->assertEquals(self::TODAY, DashboardLib::load('selling-deliveries', $this->eStructure)['days'][0]['date'], 'les jours commencent aujourd\'hui');

		// Les commandes préparées : `build()` ne s'applique pas à un décor de test, qui pose l'état voulu
		// sans passer par les gestes de la vente.
		Sale::model()->whereStructure($this->eStructure)->whereDeliveredAt(self::TODAY)->update(['preparationStatus' => Sale::PREPARED]);

		$this->assertEquals(NULL, DashboardLib::load('selling-preparing-today', $this->eStructure), 'plus rien à préparer le jour même, plus de ligne');
		$this->assertEquals(self::TOMORROW, DashboardLib::load('selling-preparing', $this->eStructure)['day'], 'la ligne suivante reste au lendemain');

	}

	/**
	 * Les jours de la carte finissent le même jour que « Ventes à venir et récoltes », que
	 * `getSoldForComingDays()` compte d'aujourd'hui inclus aux sept jours suivants (L116) : une livraison
	 * à J+7 y a son jour, celle de J+8 non.
	 */
	public function testTheDaysEndWithTheComingSales(): void {

		$this->setClock(self::NOW);

		$last = date('Y-m-d', strtotime(self::TODAY.' +'.DashboardLib::DELIVERY_DAYS.' days'));
		$after = date('Y-m-d', strtotime(self::TODAY.' +'.(DashboardLib::DELIVERY_DAYS + 1).' days'));

		$this->createDelivery($this->createCustomer('Ai dernier jour'), 20.00, $last);
		$this->createDelivery($this->createCustomer('Ai hors fenêtre'), 20.00, $after);

		$dates = array_column(DashboardLib::load('selling-deliveries', $this->eStructure)['days'], 'date');

		$this->assertTrue(in_array($last, $dates, TRUE), 'le septième jour après aujourd\'hui a son jour');
		$this->assertFalse(in_array($after, $dates, TRUE), 'le huitième non');

	}

	/**
	 * Un jour qui porte aussi des commandes préparées ou un marché reste sur la carte : la ligne du jour dit
	 * ce qui reste à préparer, la carte l'avancement et le marché, que rien d'autre ne dit sur l'accueil.
	 */
	public function testAMixedTodayStaysOnTheCard(): void {

		$this->setClock(self::NOW);

		for($i = 0; $i < 2; $i++) {
			$this->createDelivery($this->createCustomer('Ai confirmée '.$i), 10.00);
		}

		for($i = 0; $i < 5; $i++) {
			$this->createDelivery($this->createCustomer('Ai préparée '.$i), 10.00, preparationStatus: Sale::PREPARED);
		}

		// Le marché ouvert du jour : `build()` ne s'applique pas à un décor de test, qui pose le profil et
		// l'état d'un marché sans ouvrir de caisse.
		$eSaleMarket = $this->createDelivery($this->createCustomer('Ai marché'), 100.00);
		Sale::model()->update($eSaleMarket, ['profile' => Sale::MARKET, 'preparationStatus' => Sale::SELLING]);

		$this->assertEquals(2, DashboardLib::load('selling-preparing-today', $this->eStructure)['sales'], 'la ligne du jour compte les deux commandes à préparer');

		$values = DashboardLib::load('selling-deliveries', $this->eStructure, self::TODAY);

		$this->assertEquals(self::TODAY, $values['day']['date'], 'la carte garde le jour');
		$this->assertEquals(7, $values['day']['sales'], 'avec ses sept commandes');
		$this->assertEquals(5, $values['day']['prepared'], 'dont cinq préparées');
		$this->assertEquals(1, $values['day']['markets'], 'et son marché');

	}

	/**
	 * Les commandes en retard de livraison (L67, B8) : confirmées ou préparées, prévues dans les sept
	 * jours passés, et seulement pour une structure qui marque ses livraisons. La ligne mène au filtre
	 * `late` de la liste, qui en rend autant.
	 *
	 * L'horloge est posée en 2030, où la structure ne porte aucune vente : la ligne ne lit que le décor.
	 */
	public function testLateDeliveriesNeedADeliveryMarked(): void {

		$this->setClock('2030-06-15 10:00:00');

		$this->createDelivery($this->createCustomer('Ai en retard'), 30.00, '2030-06-12');

		$this->assertEquals(NULL, DashboardLib::load('selling-late', $this->eStructure), 'aucune livraison marquée depuis trente jours : pas de ligne');

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2, l\'autre structure du cas') === FALSE) {
			return;
		}

		$eCustomerOther = $this->createCustomer('Ai ailleurs');

		$this->inStructure($eStructureOther, fn() => $this->createDelivery($eCustomerOther, 10.00, '2030-06-01', Sale::DELIVERED, $eStructureOther));

		$this->assertEquals(NULL, DashboardLib::load('selling-late', $this->eStructure), 'une livraison marquée par une autre structure ne compte pas');

		$this->createDelivery($this->createCustomer('Ai livrée'), 10.00, '2030-06-01', Sale::DELIVERED);

		$this->createDelivery($this->createCustomer('Ai préparée'), 20.00, '2030-06-14', Sale::PREPARED);
		$this->createDelivery($this->createCustomer('Ai trop ancienne'), 40.00, '2030-06-07');
		$this->createDelivery($this->createCustomer('Ai du jour'), 50.00, '2030-06-15');

		$values = DashboardLib::load('selling-late', $this->eStructure);

		$this->assertEquals(2, $values['sales'], 'la confirmée et la préparée des sept jours passés, ni celle d\'il y a huit jours ni celle du jour');
		$this->assertEquals(50.0, $values['turnover'], 'pour leur montant');
		$this->assertEquals(3, $values['waitingDays'], 'la plus ancienne était prévue il y a trois jours');

		$url = DashboardLib::getUrl('selling-late', $this->eStructure, $values);

		$this->assertEquals(\structure\StructureUi::urlSellingSalesAll($this->eStructure), parse_url($url, PHP_URL_PATH), 'elle mène à la liste des ventes');

		$getBefore = $_GET;

		parse_str((string)parse_url($url, PHP_URL_QUERY), $_GET);

		// La recherche de la route `/ferme/{id}/ventes`, recopiée comme dans le test de « Préparer ».
		$search = new \Search([
			'document' => GET('document', '?int'),
			'type' => NULL,
			'ids' => GET('ids'),
			'customerName' => GET('customerName'),
			'deliveredAt' => GET('deliveredAt'),
			'delivered' => GET('delivered', '?int'),
			'preparationStatus' => GET('preparationStatus'),
			'paymentMethod' => GET('paymentMethod'),
			'paymentStatus' => GET('paymentStatus'),
			'late' => GET('late', 'bool'),
		], GET('sort'));

		$_GET = $getBefore;

		$this->assertEquals($values['sales'], SaleLib::getSalesByStructure($this->eStructure, 0, 100, $search)->count(), 'la liste ouverte par la ligne rend autant de commandes qu\'elle en annonce');

	}

	/**
	 * Le filtre `coming` de la liste des ventes, où mène le pied des ventes à venir du planning (L152) :
	 * les ventes à livrer d'ici N jours, aujourd'hui compris, ni celles d'hier ni celles d'après la fenêtre,
	 * et dans les états que le bloc compte, sauf état demandé.
	 */
	public function testComingListsTheWindow(): void {

		$this->setClock('2030-06-15 10:00:00');

		$eCustomer = $this->createCustomer('Ai à venir');

		$this->createDelivery($eCustomer, 10.00, '2030-06-14');
		$this->createDelivery($eCustomer, 20.00, '2030-06-15');
		$this->createDelivery($eCustomer, 30.00, '2030-06-22');
		$this->createDelivery($eCustomer, 40.00, '2030-06-23');
		$this->createDelivery($eCustomer, 50.00, '2030-06-16', Sale::DRAFT);
		$this->createDelivery($eCustomer, 60.00, '2030-06-17', Sale::CANCELED);
		$this->createDelivery($eCustomer, 70.00, '2030-06-15', Sale::DELIVERED);

		// Sans état demandé, la page pose une chaîne vide (`GET()`, `selling/page/index.p.php`).
		$cSale = SaleLib::getSalesByStructure($this->eStructure, 0, 100, new \Search(['coming' => 7, 'customer' => $eCustomer, 'preparationStatus' => '']));

		$deliveredAt = $cSale->getColumn('deliveredAt');
		sort($deliveredAt);

		$this->assertEquals(['2030-06-15', '2030-06-22'], $deliveredAt, 'aujourd\'hui et le septième jour, ni la veille ni le huitième jour, ni un brouillon, ni une vente annulée, ni une vente déjà livrée');

		$cSale = SaleLib::getSalesByStructure($this->eStructure, 0, 100, new \Search(['coming' => 0, 'customer' => $eCustomer, 'preparationStatus' => '']));

		$this->assertEquals(['2030-06-15'], $cSale->getColumn('deliveredAt'), 'la fenêtre du jour même ne garde que la vente à livrer aujourd\'hui, sans la vente déjà livrée (L192b)');

		$cSale = SaleLib::getSalesByStructure($this->eStructure, 0, 100, new \Search(['coming' => 7, 'customer' => $eCustomer, 'preparationStatus' => Sale::DRAFT]));

		$this->assertEquals(['2030-06-16'], $cSale->getColumn('deliveredAt'), 'un état demandé l\'emporte sur ceux du bloc');

	}

	/**
	 * Une vente saisie après sa date de livraison, que le champ de saisie écrit Confirmé, ne compte jamais
	 * en retard de livraison (HN-B46, décidé le 2026-10-31) : elle dit une livraison déjà remise. Une vente
	 * créée le jour même de sa livraison reste en retard, la commande prise le matin n'étant pas remise
	 * pour autant. La liste ouverte par la ligne les écarte de même.
	 */
	public function testSaleWrittenAfterItsDeliveryIsNeverLate(): void {

		$this->setClock('2030-06-15 10:00:00');

		$this->createDelivery($this->createCustomer('Ai livrée'), 10.00, '2030-06-01', Sale::DELIVERED);

		$this->createDelivery($this->createCustomer('Ai après coup'), 20.00, '2030-06-13', createdAt: '2030-06-14 18:00:00');
		$this->createDelivery($this->createCustomer('Ai du jour même'), 30.00, '2030-06-13', createdAt: '2030-06-13 18:00:00');

		$values = DashboardLib::load('selling-late', $this->eStructure);

		$this->assertEquals(1, $values['sales'], 'la vente saisie le lendemain de sa livraison ne compte pas, celle du jour même compte');
		$this->assertEquals(30.0, $values['turnover'], 'pour le montant de la seule vente en retard');

		$search = new \Search(['late' => TRUE]);

		$this->assertEquals(1, SaleLib::getSalesByStructure($this->eStructure, 0, 100, $search)->count(), 'le filtre « en retard » de la liste l\'écarte aussi');

	}

	/**
	 * « Préparer » mène à la liste des ventes filtrée sur son jour et sur l'état confirmé, et elle en rend
	 * autant que la ligne de file en annonce (L38, A9).
	 *
	 * Même forme que `countList()` pour les factures : l'adresse se prend à `getUrl()`, sa requête se
	 * relit par `$_GET`, et la recherche recopie celle de la route `/ferme/{id}/ventes` de
	 * `page/index.p.php`, avec la même limite assumée. Le jour est celui de l'horloge, et une commande
	 * d'un autre jour écarte un filtre qui ne regarderait que l'état.
	 */
	public function testPrepareLeadsToWhatTheQueueLineCounts(): void {

		$this->setClock(self::NOW);

		$this->assertEquals(NULL, DashboardLib::load('selling-preparing', $this->eStructure), 'aucune commande à préparer avant le décor');

		// Les commandes du jour ont leur propre ligne (L153) : celle-ci commence au lendemain, et la
		// commande du jour ne doit pas s'y compter.
		$this->createDelivery($this->createCustomer('Ai du jour'), 40.00);
		$this->createDelivery($this->createCustomer('Ai à préparer 1'), 30.00, self::TOMORROW);
		$this->createDelivery($this->createCustomer('Ai à préparer 2'), 20.00, self::TOMORROW);

		$eSaleLater = $this->createDraft(date('Y-m-d', strtotime(self::TODAY.' + 2 days')));
		// Une commande confirmée d'un autre jour de la fenêtre : `build()` ne s'applique pas à un décor de
		// test, qui pose l'état voulu sans passer par les gestes de la vente.
		Sale::model()->update($eSaleLater, ['preparationStatus' => Sale::CONFIRMED]);

		$values = DashboardLib::load('selling-preparing', $this->eStructure);
		$url = DashboardLib::getUrl('selling-preparing', $this->eStructure, $values);

		$this->assertEquals(self::TOMORROW, $values['day'], 'la ligne part du lendemain');
		$this->assertEquals(2, $values['sales'], 'la ligne annonce les deux commandes de ce jour');
		$this->assertEquals(\structure\StructureUi::urlSellingSalesAll($this->eStructure), parse_url($url, PHP_URL_PATH), 'elle mène à la liste des ventes');

		$getBefore = $_GET;

		parse_str((string)parse_url($url, PHP_URL_QUERY), $_GET);

		$search = new \Search([
			'document' => GET('document', '?int'),
			'type' => NULL,
			'ids' => GET('ids'),
			'customerName' => GET('customerName'),
			'deliveredAt' => GET('deliveredAt'),
			'delivered' => GET('delivered', '?int'),
			'preparationStatus' => GET('preparationStatus'),
			'paymentMethod' => GET('paymentMethod'),
			'paymentStatus' => GET('paymentStatus'),
		], GET('sort'));

		$_GET = $getBefore;

		$this->assertEquals($values['sales'], SaleLib::getSalesByStructure($this->eStructure, 0, 100, $search)->count(), 'la liste ouverte par « Préparer » rend autant de ventes que la ligne en annonce');

	}

	/**
	 * Les lignes d'un jour de livraison, commandes et marchés séparés, lues hors de la requête de la carte.
	 *
	 * Mêmes filtres que `DashboardLib::getDeliveryDays()` et `getDeliverySales()`, recopiés comme
	 * `countList()` recopie la recherche de la page, et sans plafond : c'est ce qui permet de comparer ce
	 * que la carte rend à un classement qu'elle n'a pas produit. Les commandes sortent dans l'ordre de la
	 * carte, montant décroissant puis identifiant décroissant.
	 */
	private function readDeliveryDay(\structure\Structure $eStructure, string $date): array {

		$cSale = Sale::model()
			->select([
				'id',
				'profile',
				'preparationStatus',
				'turnover' => new \Sql('COALESCE(priceExcludingVat, 0)', 'float')
			])
			->whereStructure($eStructure)
			->whereDeliveredAt($date)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::SELLING, Sale::PREPARED])
			->whereProfile('IN', [Sale::SALE, Sale::MARKET])
			->getCollection();

		$sales = [];
		$markets = [];

		foreach($cSale as $eSale) {

			$line = ['id' => $eSale['id'], 'turnover' => $eSale['turnover'], 'preparationStatus' => $eSale['preparationStatus']];

			if($eSale['profile'] === Sale::MARKET) {
				$markets[] = $line;
			} else {
				$sales[] = $line;
			}

		}

		usort($sales, fn(array $first, array $second) => [$second['turnover'], $second['id']] <=> [$first['turnover'], $first['id']]);

		return [$sales, $markets];

	}

	/**
	 * Un marché n'est pas une commande : son montant sort du reste, et il ne pèse pas dans le dénominateur
	 * de « x sur y déjà préparées ».
	 *
	 * ⚠️ La première assertion n'est pas une précaution, c'est le témoin lui-même. Sur un jour dont le
	 * marché vaut 0,00 €, retrancher les marchés ou ne pas les retrancher rend le même nombre : les deux
	 * versions du calcul seraient alors indistinguables et ce test passerait au vert sans rien attester.
	 */
	public function testAMarketIsNotAnOrderOfTheDay(): void {

		$this->setClock(self::NOW);

		foreach([700.00, 600.00, 500.00, 400.00, 300.00, 200.00, 100.00] as $price) {
			$this->createDelivery($this->createCustomer('Ai commande '.$price), $price, self::TOMORROW);
		}

		$this->createMarket(self::TOMORROW, 345.60);

		[$sales, $markets] = $this->readDeliveryDay($this->eStructure, self::TOMORROW);

		$turnoverMarkets = round(array_sum(array_column($markets, 'turnover')), 2);

		$this->assertEquals(1, count($markets), 'le jour du décor porte un marché, et un seul');
		$this->assertTrue($turnoverMarkets > 0, 'ce marché porte un montant non nul : à 0,00 € les deux versions du calcul rendraient le même reste et ce test n\'attesterait rien');

		$values = DashboardLib::load('selling-deliveries', $this->eStructure, self::TOMORROW);

		$this->assertEquals(self::TOMORROW, $values['day']['date'], 'le jour du décor est bien celui que la carte montre');

		// Le marché est épinglé hors du classement, qui ne retient que les commandes
		$this->assertEquals(array_column($markets, 'id'), array_column($values['markets'], 'id'), 'le marché est listé à part, hors des commandes plafonnées');
		$this->assertEquals([], array_intersect(array_column($markets, 'id'), array_column($values['sales'], 'id')), 'aucun marché ne figure parmi les commandes montrées');

		// Le dénominateur de « x sur y déjà préparées » ne compte que des commandes
		$this->assertEquals(count($sales), $values['day']['sales'], 'le nombre de commandes du jour laisse le marché dehors');
		$this->assertEquals(count($markets), $values['day']['markets'], 'le marché se compte à part');

		$hidden = array_slice($sales, count($values['sales']));

		$this->assertTrue($hidden !== [], 'le jour du décor dépasse le plafond, donc un reste existe');
		$this->assertEquals(count($hidden), $values['others'], 'le reste compte les commandes que le plafond a écartées, et rien d\'autre');
		$this->assertEquals(round(array_sum(array_column($hidden, 'turnover')), 2), round($values['othersTurnover'], 2), 'le montant du reste est celui des seules commandes écartées');

		// Le témoin : la version qui ne retranche pas les marchés rend un reste plus lourd du montant du
		// marché, et c'est cet écart-là qui prouve que le troisième terme s'applique.
		$withoutMarkets = round($values['day']['turnover'] - array_sum(array_column($values['sales'], 'turnover')), 2);

		$this->assertEquals(round($withoutMarkets - $turnoverMarkets, 2), round($values['othersTurnover'], 2), 'le reste est celui de la formule sans les marchés, diminué du montant du marché');
		$this->assertTrue(round($withoutMarkets - $values['othersTurnover'], 2) === $turnoverMarkets, 'les deux versions du calcul diffèrent exactement du montant du marché, qui atterrirait sinon dans « N autres commandes »');

	}

	/**
	 * Un marché ouvert dont les ventes ont déjà porté leur montant sur sa ligne.
	 *
	 * L'écriture ne passe pas par `MarketLib` : un marché ne prend un montant que par ses ventes livrées
	 * (`SaleLib::recalculate()`), et une vente de marché ne se livre qu'encaissée, ce qui la scelle dans
	 * `securing`. Ce que la carte lit d'un marché est sa seule ligne (`DashboardLib::getDeliveryMarkets()`),
	 * donc le décor pose cette ligne avec le montant que ses ventes y auraient reporté, sans le circuit
	 * de caisse que le test ne juge pas. `build()` n'aurait vérifié que des bornes de formulaire.
	 */
	private function createMarket(string $deliveredAt, float $price): Sale {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'profile' => Sale::MARKET,
			'type' => Sale::PRIVATE,
			'taxes' => Sale::EXCLUDING,
			'hasVat' => FALSE,
			'items' => 0,
			'preparationStatus' => Sale::SELLING,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'deliveredAt' => $deliveredAt,
			'createdAt' => $deliveredAt.' 07:00:00'
		]);

		Sale::model()->insert($eSale);

		return $eSale;

	}

	/**
	 * Chaque filtre que le pied d'un bloc pose sur la liste des ventes a son jeton dans la recherche, nommé, et
	 * chaque autre geste de la recherche le garde (L156).
	 *
	 * Un filtre de l'adresse que la recherche ne sait pas nommer se lit sous une phrase neutre, et un geste qui ne
	 * le reporterait pas le ferait tomber. Le jour des ventes du jour, qu'aucun mois ne nomme, et la fenêtre de dix
	 * jours, hors de celles que le planning propose, sont les cas qui l'ont montré : la liste rendait 108 ventes au
	 * lieu des 3 de la carte.
	 *
	 * La recherche est celle que la page prépare (`getSalesSearched()`).
	 */
	public function testEveryFilterOfTheBlocksHasItsToken(): void {

		$this->setClock(self::NOW);

		$urls = [
			DashboardLib::getUrl('selling-deliveries', $this->eStructure, ['day' => ['date' => self::TODAY]]),
			DashboardLib::getUrl('selling-preparing-today', $this->eStructure, ['day' => self::TODAY]),
			DashboardLib::getUrl('selling-preparing', $this->eStructure, ['day' => self::TOMORROW]),
			DashboardLib::getUrl('selling-drafts', $this->eStructure, NULL),
			DashboardLib::getUrl('selling-late', $this->eStructure, NULL),
			DashboardLib::getUrl('selling-shortcut-preparing', $this->eStructure, NULL),
			\planning\DashboardLib::getUrl('planning-sales', $this->eStructure, ['days' => 0]),
			\planning\DashboardLib::getUrl('planning-sales', $this->eStructure, ['days' => 7]),
			\planning\DashboardLib::getUrl('planning-sales', $this->eStructure, ['days' => 10]),
		];

		foreach($urls as $url) {

			$path = \structure\StructureUi::urlSellingSalesAll($this->eStructure);

			$this->assertEquals($path, parse_url($url, PHP_URL_PATH), $url.' mène à la liste des ventes');

			parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

			$data = $this->getSalesSearched($query);

			$fields = SaleUi::getSalesSearchFields($data->eStructure, $data->search, new \Collection(), FALSE);
			$tokens = \main\OmniboxUi::getSearchTokens($data->search, $fields, $path);
			$suggestions = \main\OmniboxUi::getSearchSuggestions($data->search, $fields, $path);

			foreach($query as $name => $value) {

				$field = array_find($fields, fn(array $field) => $field['name'] === $name);

				$this->assertTrue($field !== NULL, $url.' pose « '.$name.' », que la recherche n\'a pas');

				// Le filtre suivant se juge quand même.
				if($field === NULL) {
					continue;
				}

				$token = array_find($tokens, fn(array $token) => $token['group'] === $field['group'] and $token['value'] === (string)$value);

				$this->assertTrue($token !== NULL, $url.' pose « '.$name.' », que la recherche ne montre pas');

				if($token === NULL) {
					continue;
				}

				$this->assertDiffer(s("{group} {value}", ['group' => $field['group'], 'value' => $value]), $token['label'], $url.' pose « '.$name.' », que la recherche ne sait pas nommer');

				// Retirer un autre critère, ou en poser un autre, garde celui-ci.
				foreach(array_merge($tokens, $suggestions) as $other) {

					if(($other['typed'] ?? FALSE) or $other === $token or $other['group'] === $field['group']) {
						continue;
					}

					parse_str((string)parse_url($other['url'], PHP_URL_QUERY), $otherQuery);

					$this->assertEquals((string)$value, $otherQuery[$name] ?? NULL, $url.', « '.$other['label'].' » fait tomber « '.$name.' »');

				}

			}

		}

	}

}
?>
