<?php
namespace amap;

/**
 * Le document d'engagement (lot G3, morceau 2).
 *
 * Ce qui s'y prouve :
 * 1. un brouillon n'a pas de document : la route le refuse par `acceptEngagement()`, et aucune des
 *    deux fiches n'en montre le bouton, qu'une souscription signée montre sur les deux ;
 * 2. la route distante ne s'ouvre qu'à une adresse signée, celle que `PdfLib::build()` fabrique ;
 * 3. le document reprend les échéances de la fiche (§ 7.2 du cadrage) : mêmes montants, après une
 *    absence en déduction qui les a fait baisser, et l'absence y est barrée ;
 * 4. les conditions du contrat passent par l'éditeur, l'ordre du chèque est encodé tel quel, les
 *    moyens acceptés (D3) s'impriment quand le contrat en porte, et la signature ne rapporte
 *    l'acceptation des conditions que si le contrat en porte ;
 * 5. le règlement s'ouvre sur la phrase du mode que lit la fiche de l'adhérent (D3), celle de son
 *    mode et de son rythme, et d'aucun autre ; un contrat gardé en base à la fin du contrat dit
 *    celle du mois, dont ce rythme est l'alias ;
 * 6. le chiffre des paniers payés est celui de la ligne « Montant », en report comme en déduction ;
 * 7. le document se télécharge depuis les deux fiches ;
 * 8. une date sortie du contrat se nomme avec les mots de la fiche : « non livrée par le producteur »
 *    pour une livraison annulée, la déduction dite seulement quand la fiche la chiffre, « hors
 *    période » pour la seule date que la période du contrat laisse dehors, et l'annulation du bureau
 *    l'emporte sur celle du producteur.
 *
 * Le PDF lui-même (Puppeteer) n'est pas fabriqué ici : `PdfLib::build()` fait lire la route distante
 * par le serveur web, qui ne voit pas la transaction du test. C'est le HTML de cette route qui se
 * vérifie, rendu par sa vue.
 *
 * Lancement : dev/test package=amap file=SubscriptionEngagement
 */
class SubscriptionEngagementTest extends SubscriptionFixtureTest {

	public function testADraftHasNoDocumentAndASignedOneHasItOnBothRecords(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscriptionDraft = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Anouk'), $eProduct, $ePoint, $cDistribution->getIds()));
		$eSubscriptionSigned = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Basile'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals([\NotExpectedAction::class, 'acceptEngagement'], $this->executePage('amap/subscription:engagement', ['id' => $eSubscriptionDraft['id']], 'GET'), 'un brouillon a un document d\'engagement');

		foreach([
			'brouillon' => [$eSubscriptionDraft, FALSE],
			'signée' => [$eSubscriptionSigned, TRUE]
		] as $state => [$eSubscription, $expected]) {

			$eSubscription = SubscriptionLib::getById($eSubscription['id']);
			$link = 'href="'.PdfUi::urlEngagement($eSubscription).'"';

			// Aucun changement de formule ne passe par ce décor, ce que la route pose aussi (`$prepareFigures`).
			$eSubscription['eSubscriptionRequestChange'] = new SubscriptionRequest();
			SubscriptionLib::fillPlacesForSign($eSubscription['contract'], new \Collection([$eSubscription]));

			// L'état de la souscription se lit comme la route le lit (`$prepareFigures`).
			SubscriptionRequestLib::fillCancelWaitingBySubscriptions(new \Collection([$eSubscription['id'] => $eSubscription]));

			$producer = new SubscriptionUi()->getHeader($this->getStructure($this->structureFirst), $eSubscription, ['delivered' => 0, 'upcoming' => 0]);

			// L'en-tête annonce le prix de la distribution et nomme la formule, ce que la route pose avant
			// de le rendre (`$prepareFigures`, `page/subscription.p.php`).
			SubscriptionLib::fillAmounts($eSubscription, $cDistribution->count(), 0);
			SubscriptionLib::fillContractProducts(new \Collection([$eSubscription]));

			$member = $this->memberHeader($eStructureAmap, $eSubscription);

			$this->assertEquals($expected, str_contains($producer, $link), $state.' : document dans la roue de la fiche du producteur');
			$this->assertEquals($expected, str_contains($member, $link), $state.' : document dans la roue de la fiche de l\'adhérent');

		}

	}

	/** Sur les deux fiches, le document se télécharge par `data-ajax-download` au lieu d'ouvrir une page. */
	public function testBothRecordsWearTheProductPdfButton(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = SubscriptionLib::getById($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bérénice'), $eProduct, $ePoint, $cDistribution)['id']);

		// Aucun changement de formule ne passe par ce décor, ce que la route pose aussi (`$prepareFigures`).
		$eSubscription['eSubscriptionRequestChange'] = new SubscriptionRequest();
		SubscriptionLib::fillPlacesForSign($eSubscription['contract'], new \Collection([$eSubscription]));

		// L'état de la souscription se lit comme la route le lit (`$prepareFigures`).
		SubscriptionRequestLib::fillCancelWaitingBySubscriptions(new \Collection([$eSubscription['id'] => $eSubscription]));

		$this->connect($this->userProducer);

		$producer = new SubscriptionUi()->getHeader($this->getStructure($this->structureFirst), $eSubscription, ['delivered' => 0, 'upcoming' => 0]);

		// L'en-tête annonce le prix de la distribution et nomme la formule, ce que la route pose avant
		// de le rendre (`$prepareFigures`, `page/subscription.p.php`).
		SubscriptionLib::fillAmounts($eSubscription, $cDistribution->count(), 0);
		SubscriptionLib::fillContractProducts(new \Collection([$eSubscription]));

		$member = $this->memberHeader($eStructureAmap, $eSubscription);

		$this->assertTrue($this->isDownload($producer, PdfUi::urlEngagement($eSubscription)), 'l\'entrée PDF de la roue du producteur ne se télécharge pas');
		$this->assertTrue($this->isDownload($member, PdfUi::urlEngagement($eSubscription)), 'l\'entrée PDF de la roue de l\'adhérent ne se télécharge pas');

	}

	/**
	 * Le lien vers `$url` porte `data-ajax-download`, l'attribut dont dépend le téléchargement, quel que
	 * soit l'ordre de ses attributs.
	 */
	private function isDownload(string $html, string $url): bool {

		if(preg_match('/<a [^>]*href="'.preg_quote($url, '/').'"[^>]*>/', $html, $match) === 0) {
			return FALSE;
		}

		return str_contains($match[0], ' data-ajax-download');

	}

	public function testTheRemoteRouteOpensOnlyToASignedAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Céleste'), $eProduct, $ePoint, $cDistribution);

		$action = $this->executePageAction('amap/subscription:getEngagement', ['id' => $eSubscription['id']], 'GET');

		$this->assertTrue($action instanceof \NotAllowedAction, 'la route distante s\'ouvre sans signature : '.($action === NULL ? 'aucune action' : get_class($action)));

		$this->assertTrue(str_contains($this->engagement($eSubscription), 'Engagement'), 'la route distante signée ne rend pas le document');

	}

	public function testTheDocumentCarriesTheRecordPayments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(privatePrice: 3.5);

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Dorian'), $eProduct, $ePoint, $cDistribution);

		$eDistributionAbsent = $this->nth($cDistribution, 1);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => '']);

		$record = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);
		$document = $this->engagement($eSubscription);

		// La fiche rend l'échéancier en `util-table`, le document en `table`. Le chiffre de tête écarte
		// l'intitulé « Montant », qui est aussi une cellule de la grille.
		preg_match_all('/<div class="text-end">([0-9][^<]*)<\/div>/', $record, $match);
		$amountsRecord = $match[1];

		preg_match_all('/<td class="text-end">([^<]+)<\/td>/', $document, $match);
		$amountsDocument = $match[1];

		$this->assertEquals(2, count($amountsRecord), 'la fiche n\'affiche pas deux échéances, le contrôle ne mesure rien');
		$this->assertEquals($amountsRecord, $amountsDocument, 'le document n\'affiche pas les échéances de la fiche');

		$this->assertTrue(str_contains($document, '<span class="util-strikethrough">'.DistributionUi::getDayTitle($eDistributionAbsent['shopDate']['deliveryDate'], $this->isWithYear($eDistributionAbsent['shopDate']['deliveryDate'])).'</span>'), 'la date d\'absence n\'est pas barrée dans le document');

	}

	/**
	 * Le rang d'une absence reportée sur une date antérieure garde son propre jour, barré, et nomme la
	 * date qui accueille le panier comme celle d'un panier avancé.
	 */
	public function testTheDocumentKeepsTheDayOfAnAbsenceAdvanced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Jeanne'), $eProduct, $ePoint, $cDistribution);

		$eDistributionAbsent = $this->nth($cDistribution, 2);
		$eDistributionHost = $this->nth($cDistribution, 1);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => (string)$eDistributionHost['id']]);

		$dateAbsent = $eDistributionAbsent['shopDate']['deliveryDate'];
		$dateHost = $eDistributionHost['shopDate']['deliveryDate'];
		$document = $this->engagement($eSubscription);

		$this->assertTrue(
			str_contains($document, '<span class="util-strikethrough">'.DistributionUi::getDayTitle($dateAbsent, $this->isWithYear($dateAbsent)).'</span> <span class="color-muted">'.s("absence, panier avancé au {value}", lcfirst(DistributionUi::getDayTitle($dateHost, $this->isWithYear($dateHost)))).'</span>'),
			'le document ne garde pas le jour de l\'absence avancée ou ne nomme pas son accueil comme une avance'
		);

	}

	public function testTheDocumentWritesNoYearOnADateOfTheCurrentYear(): void {
		$this->checkDocumentYear('2026-10-20 10:00:00', FALSE, '2026-11-26');
	}

	public function testTheDocumentWritesTheYearOnADateOfTheNextYear(): void {
		$this->checkDocumentYear('2026-12-10 10:00:00', TRUE, '2027-01-21');
	}

	/**
	 * L'année sur la date barrée du document, de chaque côté du 1er janvier : une date qui ne tombe pas
	 * l'année en cours la porte. Le décor pose ses dates à trente jours du jour du test, l'horloge est
	 * donc figée pour que la date barrée tombe d'un côté puis de l'autre.
	 */
	private function checkDocumentYear(string $now, bool $withYear, string $absentAt): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock($now);

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->assertEquals($withYear, $this->isWithYear($absentAt), 'la date barrée du décor n\'est pas du côté attendu du 1er janvier, le contrôle ne mesure rien');

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Irène'), $eProduct, $ePoint, $cDistribution);

		$eDistributionAbsent = $this->nth($cDistribution, 1);

		$this->assertEquals($absentAt, $eDistributionAbsent['shopDate']['deliveryDate'], 'la deuxième date du décor n\'est pas celle que le test écrit, le contrôle ne mesure rien');

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => '']);

		$document = $this->engagement($eSubscription);

		$this->assertTrue(str_contains($document, '<span class="util-strikethrough">'.DistributionUi::getDayTitle($absentAt, $withYear).'</span>'), 'la date d\'absence ne s\'écrit pas dans le document comme son année le demande');
		$this->assertFalse(str_contains($document, '<span class="util-strikethrough">'.DistributionUi::getDayTitle($absentAt, $withYear === FALSE).'</span>'), 'la date d\'absence s\'écrit dans le document à rebours de son année');

	}

	public function testConditionsGoThroughTheEditorAndTheCheckOrderIsEncoded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : le décor veut un ordre qui porte des
		// caractères à encoder, ce que le schéma du `text8` accepte de toute façon.
		$this->tune($eContract, [
			// La forme que l'éditeur enregistre (`<main>` autour des paragraphes) : sans elle, le
			// formateur tronque le texte. Les lettres accentuées sortent en entités numériques, d'où des
			// fragments de contrôle pris de part et d'autre de l'accent.
			'conditions' => '<main><p>Paniers retirés avant 19h30</p></main>',
			'paymentCheckOrder' => 'Fournil <Chemin> & Cie'
		]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Edmée'), $eProduct, $ePoint, $cDistribution);

		$document = $this->engagement($eSubscription);

		$this->assertTrue(str_contains($document, 'readitor reador'), 'les conditions ne passent pas par l\'éditeur');
		$this->assertTrue(str_contains($document, '<p>Paniers retir'), 'le texte des conditions manque au document');
		$this->assertTrue(str_contains($document, 'avant 19h30</p>'), 'le texte des conditions sort tronqué du document');
		$this->assertTrue(str_contains($document, encode('Fournil <Chemin> & Cie')), 'l\'ordre du chèque n\'est pas encodé dans le document');
		$this->assertFalse(str_contains($document, 'Fournil <Chemin>'), 'l\'ordre du chèque sort en HTML brut');
		$this->assertTrue(str_contains($document, 'accepte les conditions particuli'), 'la signature ne rapporte pas l\'acceptation des conditions du contrat');

	}

	public function testTheDocumentSaysHowTheMemberPays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Hortense'), $eProduct, $ePoint, $cDistribution);

		$modes = [
			[Contract::SALE, NULL],
			[Contract::WALLET, NULL],
			[Contract::INVOICE, Contract::MONTHLY],
			[Contract::INVOICE, Contract::BY_DELIVERY],
			[Contract::SCHEDULE, NULL]
		];

		$online = ContractLib::acceptWalletOnline(ContractLib::getById($eContract['id'], Contract::getSelection()));

		$sentences = array_map(fn(array $mode) => SubscriptionUi::getPaymentModeForCustomer($mode[0], $mode[1], $online), $modes);

		$this->assertEquals(5, count(array_unique($sentences)), 'témoin : les cinq modes et rythmes ne rendent pas cinq phrases distinctes');

		// Chaque cas donne le mode, le rythme et la position de la phrase attendue.
		$cases = [];

		foreach($modes as $position => [$paymentMode, $invoicing]) {
			$cases[] = [$paymentMode, $invoicing, $position];
		}

		// L'échéancier annonce la carte quand la recharge en ligne la porte (lot L1b), comme la cagnotte.
		$this->assertTrue(SubscriptionUi::getPaymentModeForCustomer(Contract::SCHEDULE, NULL, TRUE) !== SubscriptionUi::getPaymentModeForCustomer(Contract::SCHEDULE, NULL, FALSE), 'l\'échéancier dit la même phrase avec et sans la carte');

		foreach($cases as [$paymentMode, $invoicing, $expected]) {

			// Écrit sans `build()` (dispense des tests, CLAUDE.md) : il ne vérifierait que l'appartenance des
			// deux valeurs à leur enum, et `PaymentModeTest` éprouve le mode par la route des réglages.
			// Par le Lib, qui refait les échéances de la souscription quand le mode change.
			$eContract['paymentMode'] = $paymentMode;
			$eContract['invoicing'] = $invoicing ?? Contract::MONTHLY;
			ContractLib::update($eContract, ['paymentMode', 'invoicing']);

			$document = $this->engagement($eSubscription);

			$this->assertFalse(str_contains($document, 'Vous remettez '), 'le document en '.$paymentMode.' '.$invoicing.' dit la phrase des chèques d\'avance');

			foreach($sentences as $other => $sentence) {

				if($other === $expected) {
					$this->assertTrue(str_contains($document, '<p>'.$sentence.'</p>'), 'le document en '.$paymentMode.' '.$invoicing.' ne dit pas « '.$sentence.' »');
				} else {
					$this->assertFalse(str_contains($document, $sentence), 'le document en '.$paymentMode.' '.$invoicing.' dit aussi « '.$sentence.' »');
				}

			}

		}

	}

	public function testTheDocumentCarriesTheAcceptedMethods(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Le décor accepte les espèces, que la publication exige : ce cas part d'un contrat qui n'en
		// accepte aucun, comme un contrat ouvert avant cette règle.
		$this->tune($eContract, ['paymentMethods' => []]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Gisèle'), $eProduct, $ePoint, $cDistribution);

		$this->assertFalse(str_contains($this->engagement($eSubscription), s("Moyens acceptés")), 'un contrat sans moyen accepté en imprime le libellé');

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructureProducer, \payment\MethodLib::CHECK);
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructureProducer, \payment\MethodLib::TRANSFER);

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : l'étape `available` ne refuserait aucun
		// de ces deux moyens, que la structure productrice encaisse, et le réglage est éprouvé par sa
		// route dans `ContractSettingsForm.t.php`.
		$this->tune($eContract, ['paymentMethods' => [$eMethodCheck['id'], $eMethodTransfer['id']]]);

		$document = $this->engagement($eSubscription);

		$this->assertTrue(str_contains($document, s("Moyens acceptés")), 'le document ne nomme pas les moyens acceptés');
		$this->assertTrue(str_contains($document, ContractUi::getPaymentMethods(new \Collection([$eMethodCheck, $eMethodTransfer]))), 'le document n\'imprime pas les moyens acceptés du contrat');

	}

	/**
	 * L'IBAN et le libellé que l'adhérent recopie dans son virement, sur les trois écrans où il lit son
	 * règlement : le formulaire avant « Je m'engage », la fiche de la souscription et le document
	 * d'engagement. Ni sans le virement parmi les moyens, ni sous un mode qui ne règle pas à chaque
	 * distribution, où l'IBAN reste en base sans servir.
	 */
	public function testTheTransferShowsItsIbanAndLabelWhereTheMemberReadsHisPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eMethodCash = \payment\MethodLib::getByFqn($eStructureProducer, \payment\MethodLib::CASH);
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructureProducer, \payment\MethodLib::TRANSFER);

		$iban = 'FR76 3000 6000 0112 3456 7890 189';

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : le réglage du virement est éprouvé par
		// sa route dans `ContractSettingsForm.t.php`, ce cas ne lit que son affichage.
		$this->tune($eContract, ['paymentMode' => Contract::SALE, 'paymentMethods' => [$eMethodCash['id'], $eMethodTransfer['id']], 'paymentIban' => str_replace(' ', '', $iban), 'paymentTransferLabel' => 'zzPanier & Verger']);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Gisèle'), $eProduct, $ePoint, $cDistribution);

		$screens = fn() => [
			'le formulaire de souscription' => [$this->subscribeForm($eStructureAmap, ContractLib::getById($eContract['id']), FALSE), 'zzPanier &amp; Verger ZZTEST G2 Élise'],
			'la fiche de la souscription' => [$this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE), 'zzPanier &amp; Verger ZZTEST G2 Gisèle'],
			'le document d\'engagement' => [$this->engagement($eSubscription), 'zzPanier &amp; Verger ZZTEST G2 Gisèle']
		];

		foreach($screens() as $screen => [$html, $label]) {
			$this->assertTrue(str_contains($html, $iban), $screen.' ne donne pas l\'IBAN du contrat par groupes de quatre');
			$this->assertTrue(str_contains($html, $label), $screen.' ne donne pas le libellé du virement suivi du nom de l\'adhérent, échappé');
		}

		foreach([
			'sans le virement parmi les moyens' => ['paymentMethods' => [$eMethodCash['id']]],
			'sous l\'échéancier' => ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10)]]
		] as $case => $values) {

			$this->tune($eContract, ['paymentMode' => Contract::SALE, 'paymentDates' => NULL, 'paymentMethods' => [$eMethodCash['id'], $eMethodTransfer['id']]]);
			$this->tune($eContract, $values);

			foreach($screens() as $screen => [$html]) {
				$this->assertFalse(str_contains($html, $iban), $screen.' donne l\'IBAN '.$case);
			}

		}

	}

	/**
	 * Sans conditions particulières, la signature ne construit pas leur case, même postée, et le
	 * document n'affirme pas l'acceptation d'un texte qu'il ne porte pas.
	 */
	public function testAContractWithoutConditionsDoesNotClaimTheirAcceptance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : le décor pose l'absence de conditions,
		// que le schéma accepte, la colonne étant nullable.
		$this->tune($eContract, ['conditions' => NULL]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Fanny'), $eProduct, $ePoint, $cDistribution);

		// La signature a posté la case comme un navigateur qui l'aurait gardée : sans conditions au
		// contrat, elle ne se construit pas, et la souscription ne porte pas leur acceptation.
		$this->assertFalse((bool)SubscriptionLib::getById($eSubscription['id'])['acceptConditions'], 'la souscription porte l\'acceptation de conditions que le contrat n\'a pas');

		$document = $this->engagement($eSubscription);

		$this->assertFalse(str_contains($document, 'accepte les conditions particuli'), 'le document affirme l\'acceptation de conditions que le contrat ne porte pas');
		$this->assertFalse(str_contains($document, 'Conditions particuli'), 'le document montre un bloc de conditions vide');

	}

	public function testTheBasketsPaidMatchTheAmountLineWhenAbsencesArePostponed(): void {
		$this->checkBasketsPaid(Contract::POSTPONE, 'Gaspard', 0);
	}

	public function testTheBasketsPaidMatchTheAmountLineWhenAbsencesAreDeducted(): void {
		$this->checkBasketsPaid(Contract::DEDUCT, 'Hélène', 1);
	}

	/**
	 * Le chiffre en tête du document et la ligne « Montant » comptent la même chose. En report, le
	 * panier d'une absence est payé et livré plus tard : il compte, alors qu'il sort des distributions
	 * retenues. En déduction, il ne compte pas.
	 */
	private function checkBasketsPaid(string $absence, string $name, int $deducted): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : le décor choisit le régime, une valeur
		// de l'enum que le schéma accepte.
		$this->tune($eContract, ['absence' => $absence]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $name), $eProduct, $ePoint, $cDistribution);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($this->nth($cDistribution, 1))
			->get();

		$postponedTo = ($absence === Contract::POSTPONE) ? (string)$this->nth($cDistribution, 2)['id'] : '';

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => $postponedTo]);

		$document = $this->engagement($eSubscription);

		$this->assertEquals(1, preg_match('/<div class="pdf-figure-value">(\d+)<\/div><div class="pdf-figure-label">distributions?<\/div>/', $document, $figure), $absence.' : le chiffre des paniers payés manque au document');
		$this->assertEquals(1, preg_match('/(\d+)&nbsp;×&nbsp;[^<]+ = <b>/', $document, $line), $absence.' : la ligne Montant manque au document');

		$this->assertEquals($cDistribution->count() - $deducted, (int)$figure[1], $absence.' : le document ne compte pas les paniers payés');
		$this->assertEquals($line[1], $figure[1], $absence.' : le chiffre des paniers payés contredit la ligne Montant');

	}

	public function testADeliveryCanceledByTheProducerReadsNotDelivered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Irène'), $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 1);

		$this->cancelDelivery($eContract, $eDistribution);

		$this->assertLine($this->engagement($eSubscription), $cDistribution, $eDistribution, FALSE, s("non livrée par le producteur, distribution déduite"), 'le document ne nomme pas la livraison annulée par le producteur comme la fiche');

	}

	public function testAnAbsenceOnADeliveryCanceledByTheProducerDeductsNothingMore(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : le décor choisit le régime, une valeur
		// de l'enum que le schéma accepte, avant toute absence qui le verrouillerait.
		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Jules'), $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 1);

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->subscriptionDistribution($eSubscription, $eDistribution), ['postponedTo' => '']);

		$this->cancelDelivery($eContract, $eDistribution);

		$this->assertLine($this->engagement($eSubscription), $cDistribution, $eDistribution, TRUE, s("non livrée par le producteur"), 'le document dit une déduction que la fiche ne chiffre pas, ou ne nomme pas la cause');

	}

	public function testOnlyADateOutsideThePeriodReadsOutsideThePeriod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Karim'), $eProduct, $ePoint, $cDistribution);

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : le décor ramène la fin du contrat à la
		// troisième date pour laisser la quatrième hors de la période, comme ContractPage. `build()`
		// aurait vérifié les étapes `pair` et `consistency` de `endAt`, qu'une fin posée après le début
		// d'une période déjà ouverte satisfait.
		$eContract['endAt'] = $this->nth($cDistribution, 2)['shopDate']['deliveryDate'];
		ContractLib::update($eContract, ['endAt']);

		$this->assertLine($this->engagement($eSubscription), $cDistribution, $this->nth($cDistribution, 3), FALSE, s("hors période"), 'le document ne dit plus hors période la date que la période laisse dehors');

	}

	public function testAnOrderOnADeliveryCanceledByTheProducerReadsOrderDeducted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistribution = $this->nth($cDistribution, 1);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '1',
			$eDistribution['id'].'_'.$eProductSecond['id'] => '2'
		]);

		$this->cancelDelivery($eContract, $eDistribution);

		$products = encode($eProduct['name']).'&nbsp;×&nbsp;1, '.encode($eProductSecond['name']).'&nbsp;×&nbsp;2';

		$this->assertLine($this->engagement($eSubscription), $cDistribution, $eDistribution, FALSE, $products.', '.s("non livrée par le producteur").', '.s("commande déduite"), 'le document ne dit pas la commande déduite d\'une livraison annulée par le producteur');

	}

	public function testTheCancellationOfTheBureauPrevailsOverTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Léon'), $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 1);

		$this->cancelDelivery($eContract, $eDistribution);
		$this->cancelCollection($eDistribution);

		$this->assertLine($this->engagement($eSubscription), $cDistribution, $eDistribution, FALSE, s("annulée"), 'le document nomme encore le producteur sur une date que le bureau a annulée');

	}

	public function testAnAbsencePostponedFromACanceledDateSaysTheBasketDeducted(): void {
		$this->checkCanceledAbsence(3.5, 'Mona', s("annulée, distribution déduite"));
	}

	public function testAnAbsencePostponedFromACanceledDateWithNothingToDeductSaysCanceled(): void {
		$this->checkCanceledAbsence(0.0, 'Nadia', s("annulée"));
	}

	/**
	 * Une absence reportée, puis la date annulée par le bureau sans report : la déduction ne se dit que
	 * si la fiche la chiffre (`amountWithdrawn`), et un panier à prix nul n'en a aucune.
	 */
	private function checkCanceledAbsence(float $price, string $firstName, string $note): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, $price);

		// Écrit sans `build()` (dispense des tests, CLAUDE.md) : le décor choisit le régime, une valeur
		// de l'enum que le schéma accepte, avant toute absence qui le verrouillerait.
		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 1);

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->subscriptionDistribution($eSubscription, $eDistribution), ['postponedTo' => (string)$this->nth($cDistribution, 2)['id']]);

		$this->cancelCollection($eDistribution);

		$this->assertLine($this->engagement($eSubscription), $cDistribution, $eDistribution, TRUE, $note, 'à '.$price.' € le panier, le document dit une déduction que la fiche ne chiffre pas, ou tait celle qu\'elle chiffre');

	}

	/** La ligne entière d'une date au document : son jour, barré pour une absence, et sa note. */
	private function assertLine(string $document, \Collection $cDistribution, Distribution $eDistribution, bool $struck, string $note, string $message): void {

		$day = DistributionUi::getDayTitle($eDistribution['shopDate']['deliveryDate'], $this->isWithYear($eDistribution['shopDate']['deliveryDate']));
		$expected = '<div class="amap-engagement-day">'.($struck ? '<span class="util-strikethrough">'.$day.'</span>' : $day).' <span class="color-muted">'.$note.'</span></div>';

		$found = preg_match('/<div class="amap-engagement-day">(?:<span class="util-strikethrough">)?'.preg_quote($day, '/').'.*?<\/div>/', $document, $match);

		$this->assertEquals($expected, ($found === 1) ? $match[0] : 'aucune ligne pour '.$day, $message);

	}

	/** Le producteur annule sa livraison par sa page. */
	private function cancelDelivery(Contract $eContract, Distribution $eDistribution): void {

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/index:doCancelDelivery', [
				'id' => $eContract['producer']['producer']['id'],
				'producer' => $eContract['producer']['id'],
				'distribution' => $eDistribution['id'],
				'message' => ''
			]),
			'scène impossible : le producteur n\'annule pas sa livraison'
		);

	}

	/** Le bureau annule la distribution sans report, par sa page. */
	private function cancelCollection(Distribution $eDistribution): void {

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', ['ids' => [$eDistribution['id']]]), 'scène impossible : le bureau n\'annule pas la distribution sans report');

	}

	private function subscriptionDistribution(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

}
?>
