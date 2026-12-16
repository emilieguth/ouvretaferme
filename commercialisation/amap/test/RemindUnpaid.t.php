<?php
namespace amap;

/**
 * La relance de ce qui reste à régler après une distribution (lot temps du chantier amap-oeil-neuf) :
 *
 * 1. la vente livrée d'un contrat réglé à la distribution part entre sept et trente jours après la
 *    date, ni avant ni après, et plus rien ne part une fois encaissée ;
 * 2. un second passage n'envoie rien, la distribution étant réservée ;
 * 3. sous l'échéancier, l'échéance échue avant la distribution part avec elle, et sort une
 *    fois notée réglée ; elle ne revient pas avec la distribution suivante ;
 * 4. l'e-mail relance la vente livrée, porte le lien qui éteint le rappel, et éteindre le rappel sur
 *    la souscription la fait sortir ;
 * 5. sur facture, la facture émise non réglée part avec la première distribution de l'AMAP qui
 *    suit sa date, même quand la souscription n'y est plus servie, et une seule fois ;
 * 6. le texte que le bureau personnalise est celui qui part, le pied de désinscription restant hors
 *    du modèle, et « Réinitialiser » retire le modèle ;
 * 7. un avoir n'est jamais relancé, ni avec sa distribution ni au rattrapage.
 *
 * L'envoi se lit sur le compte que rend `RemindLib::remindUnpaidByAmap()` et sur les destinataires
 * que prépare `RemindLib::getUnpaidRecipients()`, comme `RemindPaymentTest`, jamais sur `mailEmail`.
 *
 * Décor : `SubscriptionFixtureTest`, dont la saison part à trente jours, une distribution par
 * semaine.
 *
 * Lancement : dev/test package=amap file=RemindUnpaid
 */
class RemindUnpaidTest extends SubscriptionFixtureTest {

	public function testTheDeliveredSaleGoesInsideTheWindowUntilPaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$eCustomer = $this->member($eStructureAmap, 'Noé');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		$this->turnOn($eStructureAmap);

		$this->setClock($this->after($eDistribution, 6).' 09:00:00');

		$this->assertFalse($this->due($eStructureAmap)->offsetExists($eDistribution['id']), 'la relance part avant que le producteur ait eu une semaine pour encaisser');

		$this->setClock($this->after($eDistribution, 31).' 09:00:00');

		$this->assertFalse($this->due($eStructureAmap)->offsetExists($eDistribution['id']), 'la relance part encore un mois après la date');

		$this->setClock($this->after($eDistribution, 10).' 09:00:00');

		$this->assertEquals([$eDistribution['id']], array_values($this->due($eStructureAmap)->getIds()), 'la distribution passée depuis dix jours n\'est pas à relancer');

		$recipients = $this->recipients($eStructureAmap, $eDistribution);

		$this->assertEquals([$eCustomer['id']], array_keys($recipients), 'la vente livrée et non réglée ne fait pas partir l\'e-mail');
		$this->assertEquals(1, count($recipients[$eCustomer['id']]['payers']), 'une ligne par vente');
		$this->assertEquals([], $recipients[$eCustomer['id']]['payments'], 'une échéance s\'y glisse en mode vente');

		$this->assertTrue(array_values($recipients[$eCustomer['id']]['payers'])[0]['payer']->is($eSale), 'la ligne relancée n\'est pas la vente livrée');

		[, , $html] = $this->mail($eStructureAmap, $eDistribution, $recipients[$eCustomer['id']]);

		$this->assertEquals(1, substr_count($html, '/rappels/arreter?key='), 'l\'e-mail n\'a pas son lien pour éteindre le rappel');

		$this->unsubscribe($eStructureAmap, $eSubscription, $eCustomer);

		$this->assertEquals([], $this->recipients($eStructureAmap, $eDistribution), 'la souscription désinscrite reste dans la relance');

		$this->resubscribe($eSubscription);

		// Sans `build()` : le règlement n'est pas ce que le cas éprouve, seulement l'état qu'il laisse,
		// et `paymentStatus` est la colonne que lit `SaleLib::getUnpaidBySubscriptions()`.
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::PAID]);

		$this->assertEquals([], $this->recipients($eStructureAmap, $eDistribution), 'une vente encaissée reste à relancer');

	}

	public function testACreditNoteIsNeverReminded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$eCustomer = $this->member($eStructureAmap, 'Noé');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		$this->turnOn($eStructureAmap);

		$this->setClock($this->after($eDistribution, 10).' 09:00:00');

		// La lecture des ventes livrées au rattrapage, sur toute la saison.
		$late = fn() => RemindUnpaidLib::getUnpaidLateShopDates(new \Collection([$eSubscription]), '2000-01-01', \Clock::date())->getIds();

		$this->assertEquals([$eCustomer['id']], array_keys($this->recipients($eStructureAmap, $eDistribution)), 'témoin : la vente livrée et non réglée n\'est pas relancée');
		$this->assertEquals([$eDistribution['shopDate']['id']], array_values($late()), 'témoin : la vente livrée et non réglée n\'est pas à rappeler au rattrapage');

		// La vente devient un avoir que rien n'a encore remboursé. Sans `build()` : le prix est calculé par
		// les lignes et le statut par les règlements, et ce sont les deux colonnes que lit la relance.
		\selling\Sale::model()->update($eSale, [
			'priceExcludingVat' => -10.0,
			'priceIncludingVat' => -10.55,
			'paymentStatus' => \selling\Sale::NOT_PAID
		]);

		$this->assertEquals([], $late(), 'l\'avoir est à rappeler au rattrapage');
		$this->assertEquals([], $this->recipients($eStructureAmap, $eDistribution), 'l\'avoir est relancé comme un impayé');

	}

	public function testASecondPassSendsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$this->engage($eStructureAmap, $eContract, $this->member($eStructureAmap, 'Léa'), $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $this->member($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		foreach(\selling\Sale::model()->select(['id'])->whereShopDate($eDistribution['shopDate'])->getCollection() as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		$this->turnOn($eStructureAmap);

		$this->setClock($this->after($eDistribution, 10).' 09:00:00');

		$this->assertEquals(2, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'un e-mail à chacun des deux adhérents');

		$this->setClock($this->after($eDistribution, 10).' 09:01:00');

		$this->assertEquals(0, RemindLib::remindUnpaidByAmap($this->configuration($eStructureAmap)), 'un second passage envoie de nouveau');
		$this->assertFalse(DistributionLib::reserveUnpaidEmail(new Distribution(['id' => $eDistribution['id']])), 'une seconde réservation touche la distribution');

	}

	public function testUnderTheScheduleTheExpiredPaymentGoesOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(60)]]);

		$eCustomer = $this->member($eStructureAmap, 'Agathe');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'dueAt'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC])
			->getCollection();

		$eSubscriptionPaymentFirst = $cSubscriptionPayment->first();

		$this->turnOn($eStructureAmap);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$this->setClock($this->after($eDistributionFirst, 10).' 09:00:00');

		$recipients = $this->recipients($eStructureAmap, $eDistributionFirst);

		$this->assertEquals([$eCustomer['id']], array_keys($recipients), 'l\'échéance échue avant la première date ne fait pas partir l\'e-mail');
		$this->assertEquals([$eSubscriptionPaymentFirst['id']], array_map(fn(SubscriptionPayment $e) => $e['id'], $recipients[$eCustomer['id']]['payments']), 'l\'e-mail ne porte pas la seule échéance échue');
		$this->assertEquals([], $recipients[$eCustomer['id']]['payers'], 'une vente s\'y glisse sous l\'échéancier');

		$this->assertEquals([], $this->recipients($eStructureAmap, $eDistributionSecond), 'l\'échéance revient avec la distribution suivante');

		$this->connect($this->userProducer);
		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($eSubscriptionPaymentFirst['id']), $this->methodCash());

		$this->assertEquals([], $this->recipients($eStructureAmap, $eDistributionFirst), 'l\'échéance notée réglée reste à relancer');

	}

	public function testOnInvoiceTheInvoiceGoesWithTheDistributionThatFollowsIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		$eCustomer = $this->member($eStructureAmap, 'Agathe');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);
		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistributionFirst['id']));
		$this->updatePreparationStatus($this->saleOn($eDistributionFirst), \selling\Sale::DELIVERED);

		// La souscription finit à la première date : la facture de fin de contrat arrive après sa
		// dernière livraison, et la distribution qui la rappelle ne la sert plus.
		SubscriptionDistributionLib::deleteAfterBySubscription($eSubscription, $this->getDeliveryDate($eDistributionFirst));

		$this->turnOn($eStructureAmap);

		$this->setClock($this->after($eDistributionFirst, 2).' 09:00:00');

		$this->invoice($this->saleOn($eDistributionFirst));

		$this->assertEquals([], $this->recipients($eStructureAmap, $eDistributionFirst), 'la facture émise après la distribution est rappelée avec elle');

		$recipients = $this->recipients($eStructureAmap, $eDistributionSecond);

		$this->assertEquals([$eCustomer['id']], array_keys($recipients), 'la facture émise avant la distribution suivante ne part pas avec elle alors que la souscription n\'y est plus servie');
		$this->assertEquals([\selling\Invoice::class], array_map(fn(array $line) => $line['payer']::class, $recipients[$eCustomer['id']]['payers']), 'la ligne rappelée n\'est pas la facture');

		$this->assertEquals([], $this->recipients($eStructureAmap, $this->nth($cDistribution, 2)), 'la facture revient avec la distribution d\'après');

	}

	/** La scène, le contrat passé au mode voulu. */
	public function testTheCustomizedTextIsTheOneThatLeaves(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$eCustomer = $this->member($eStructureAmap, 'Noé');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		$eSale = $this->saleOn($eDistribution);
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		$this->turnOn($eStructureAmap);

		$this->setClock($this->after($eDistribution, 10).' 09:00:00');

		$this->connect(self::USER);

		$type = Configuration::CUSTOMIZE_REMIND_UNPAID;

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('mail/customize:create', ['structure' => $eStructureAmap['id'], 'type' => $type], 'GET'), 'le panneau s\'ouvre sur l\'exemple fabriqué');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doCreate', [
			'structure' => $eStructureAmap['id'],
			'type' => $type,
			'subject' => '@customer, encore à régler',
			'template' => "Bonjour @customer,\n\n@payments\n@structure"
		]), 'le panneau enregistre le titre et le contenu');

		$recipients = $this->recipients($eStructureAmap, $eDistribution);

		[$title, $text, $html] = $this->mail($eStructureAmap, $eDistribution, $recipients[$eCustomer['id']]);

		$this->assertEquals('Noé, encore à régler', $title, 'le titre personnalisé remplace ses variables');
		$this->assertTrue(str_starts_with($text, "Bonjour Noé,\n\n"), 'le contenu personnalisé part');
		$this->assertTrue(str_contains($html, \util\TextUi::money(\selling\Sale::model()->select(['priceIncludingVat'])->whereId($eSale)->get()['priceIncludingVat'])), 'le bloc des règlements est rendu');
		$this->assertEquals(1, substr_count($html, '/rappels/arreter?key='), 'le pied garde son lien de désinscription, hors du modèle');
		$this->assertEquals(1, substr_count($text, '/rappels/arreter?key='), 'et la version texte garde son adresse');

		$eCustomize = \mail\CustomizeLib::getByType($eStructureAmap, $type);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doDelete', ['id' => $eCustomize['id']]), '« Réinitialiser »');

		$this->assertTrue(\mail\CustomizeLib::getByType($eStructureAmap, $type)->empty(), 'et le texte par défaut ne revient pas');

	}

	/**
	 * La relance des impayés suit la rubrique : rappels éteints, délai des règlements réglé, la passe
	 * entière ne relance rien ; rallumés, la même distribution part.
	 */
	public function testTheRemindOffStopsTheWholePass(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$this->engage($eStructureAmap, $eContract, $this->member($eStructureAmap, 'Léa'), $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		foreach(\selling\Sale::model()->select(['id'])->whereShopDate($eDistribution['shopDate'])->getCollection() as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		$this->features($eStructureAmap, ['remind']);
		$this->turnOn($eStructureAmap);
		$this->features($eStructureAmap, []);

		$this->setClock($this->after($eDistribution, 10).' 09:00:00');

		RemindLib::remindUnpaid();

		$this->assertEquals(NULL, $this->unpaidEmailedAt($eDistribution), 'rappels éteints, la relance réserve la distribution');

		$this->features($eStructureAmap, ['remind']);

		RemindLib::remindUnpaid();

		$this->assertTrue($this->unpaidEmailedAt($eDistribution) !== NULL, 'rappels rallumés, la relance ne part pas');

	}

	private function unpaidEmailedAt(Distribution $eDistribution): ?string {

		return Distribution::model()
			->whereId($eDistribution)
			->getValue('unpaidEmailedAt');

	}

	/**
	 * Les fonctionnalités de l'AMAP, posées telles quelles : l'interrupteur n'en poste qu'une à la
	 * fois, et `Feature.t.php` éprouve le geste.
	 */
	private function features(\structure\Structure $eStructureAmap, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

	}

	private function modeScene(string $paymentMode): array {

		$this->connect(self::USER);

		$scene = $this->scene(3);

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// un état du contrat, que `PaymentModeTest` éprouve par la route des réglages.
		$this->tune($scene[1], ['paymentMode' => $paymentMode]);

		return $scene;

	}

	/** Le rappel des règlements allumé, comme le bureau l'allume depuis la page des Rappels. */
	private function turnOn(\structure\Structure $eStructureAmap): void {

		$this->connect(self::USER);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateRemind', [
			'amap' => $eStructureAmap['id'],
			'remindDistributionDays' => '',
			'remindPaymentDays' => '1'
		]), 'le réglage des règlements s\'enregistre');

		$this->forgetSeed();

	}

	/** Le jour qui suit cette distribution de tant de jours. */
	private function after(Distribution $eDistribution, int $days): string {
		return new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+'.$days.' days')->format('Y-m-d');
	}

	/** Les distributions que la passe relancerait à l'heure qu'il est. */
	private function due(\structure\Structure $eStructureAmap): \Collection {

		[$daysMin, $daysMax] = RemindLib::UNPAID_DAYS;

		return DistributionLib::getUnpaidDue($eStructureAmap, date('Y-m-d', \Clock::shift('-'.$daysMax.' days')), date('Y-m-d', \Clock::shift('-'.$daysMin.' days')));

	}

	/** Cette distribution telle que la passe la lit, avec la date de la précédente. */
	private function dueOne(\structure\Structure $eStructureAmap, Distribution $eDistribution): Distribution {

		$cDistribution = DistributionLib::getUnpaidDue($eStructureAmap, '2000-01-01', '2100-01-01');
		DistributionLib::fillWithYear($cDistribution);

		$this->assertTrue($cDistribution->offsetExists($eDistribution['id']), 'la distribution n\'est pas lue par la passe');

		return $cDistribution[$eDistribution['id']];

	}

	private function recipients(\structure\Structure $eStructureAmap, Distribution $eDistribution): array {
		return RemindLib::getUnpaidRecipients($this->configuration($eStructureAmap)['amap'], $this->dueOne($eStructureAmap, $eDistribution));
	}

	/** L'e-mail que la passe construit pour ce destinataire. */
	private function mail(\structure\Structure $eStructureAmap, Distribution $eDistribution, array $recipient): array {

		$eDistributionMail = $this->dueOne($eStructureAmap, $eDistribution);
		$eDistributionMail['eConfiguration'] = $this->configuration($eStructureAmap);
		$eDistributionMail['recipient'] = $recipient;

		return MailUi::getUnpaidRemindMail($eDistributionMail, \mail\CustomizeLib::getByType($eStructureAmap, Configuration::CUSTOMIZE_REMIND_UNPAID));

	}

	/** La configuration telle que la passe la lit. */
	private function configuration(\structure\Structure $eStructureAmap): Configuration {

		return Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'remindPaymentDays'])
			->whereAmap($eStructureAmap)
			->get();

	}

	/** Un adhérent joignable, dont l'adresse ne fait partir aucun e-mail en dev. */
	private function member(\structure\Structure $eStructureAmap, string $firstName): \selling\Customer {

		$eCustomer = $this->customer($eStructureAmap, $firstName);

		$fw = new \FailWatch();

		$eCustomer->build(['email'], ['email' => 'zztest-unpaid-'.uniqid().'@example.org'], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adresse de '.$firstName.' refusée : '.json_encode($fw->get())));

		\selling\CustomerLib::update($eCustomer, ['email']);

		return $eCustomer;

	}

	private function unsubscribe(\structure\Structure $eStructureAmap, Subscription $eSubscription, \selling\Customer $eCustomer): void {

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:doUnsubscribe', [
			'id' => $eStructureAmap['id'],
			'key' => RemindLib::getUnsubscribeKey($eSubscription, $eCustomer, 'remindPayment')
		]), 'la désinscription s\'enregistre');

	}

	/**
	 * Le rappel rallumé sur la souscription. Sans `build()` : le décor revient à l'état d'avant la
	 * désinscription, que la route vient d'éprouver.
	 */
	private function resubscribe(Subscription $eSubscription): void {
		Subscription::model()->update($eSubscription, ['remindPayment' => TRUE]);
	}

	/**
	 * La facture émise de cette vente, par la route que le bouton de l'écran de facturation poste. La
	 * fiche légale est écrite en direct et non par `build()` : elle n'est pas ce que le test éprouve,
	 * et la facture ne veut que les trois colonnes que lit `isLegalInfo()`.
	 */
	private function invoice(\selling\Sale $eSale): void {

		\structure\Structure::model()->update($this->getStructure($this->structureFirst), [
			'legalName' => 'zzTest Fournil du Chemin creux',
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

		$this->connect($this->userProducer);

		$this->assertEquals(\RedirectAction::class, $this->executePage('selling/invoice:doCreateMonthly', [
			'structure' => $this->structureFirst,
			'sales' => [(string)$eSale['id']],
			'date' => \Clock::date(),
			'dueDate' => '',
			'paymentCondition' => '',
			'header' => '',
			'footer' => '',
			'status' => \selling\Invoice::CONFIRMED
		])[0], 'témoin : la facture de la vente est refusée');

		$this->assertEquals(\selling\Invoice::CONFIRMED, \selling\Sale::model()
			->select(['invoice' => ['status']])
			->whereId($eSale)
			->get()['invoice']['status'], 'témoin : la vente n\'est pas sur une facture émise');

	}

	private function saleOn(Distribution $eDistribution): \selling\Sale {

		return \selling\Sale::model()
			->select(['id'])
			->whereShopDate($eDistribution['shopDate'])
			->get();

	}

}
?>
