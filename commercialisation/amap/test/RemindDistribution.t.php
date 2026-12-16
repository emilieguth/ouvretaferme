<?php
namespace amap;

/**
 * L'e-mail de la distribution (L22) : un seul e-mail par adhérent et par distribution, envoyé un nombre
 * de jours réglé par l'AMAP avant elle, qui reprend la carte de la date de son espace.
 *
 * 1. l'e-mail porte le point de retrait puis le tableau du producteur : chaque morceau y est une fois,
 *    dans l'ordre, sur le texte par défaut comme sur un texte personnalisé, et le nom saisi d'un
 *    point y est échappé en HTML, gardé tel quel en texte brut ;
 * 2. rien ne part avant le délai du réglage, la distribution part le jour où elle entre dans la
 *    fenêtre, et une passe manquée se rattrape tant qu'elle n'est pas passée ;
 * 3. une distribution ne part qu'une fois, et une date annulée jamais ;
 * 4. seul reçoit l'e-mail un adhérent joignable qui retire quelque chose : ni un panier absent, ni
 *    celui qui a arrêté l'e-mail, ni une fiche sans adresse ou désactivée ;
 * 5. une commande par date encore ouverte fait partir l'e-mail, et plus une fois close : la carte rend
 *    alors une autre date que celle que la passe a réservée ;
 * 6. d'une souscription partagée un jeudi sur deux, chacun ne reçoit que ses jeudis ;
 * 7. le réglage nait vide, la page l'écrit et le vide, et une AMAP ne lit pas les dates de sa voisine ;
 * 8. le lien de pied ouvre une page qui n'écrit rien, ses boutons arrêtent et reprennent l'e-mail pour
 *    la fiche, et chaque bouton n'accepte que sa clé ;
 * 9. une fusion de fiches garde un seul arrêt, et le lien de la fiche absorbée ne vaut plus.
 *
 * L'envoi se lit sur le compte que rend `RemindLib::remindDistributionByAmap()` et sur les
 * destinataires qu'il prépare, jamais sur `mailEmail` : en dev, `SendLib::send()` n'écrit aucune ligne
 * pour une adresse hors de `MailSetting::$devSendOnly` (même choix que `DutyRemind.t.php`).
 *
 * Décor : `SubscriptionFixtureTest`, dont la saison part à trente jours : toutes ses dates sont à venir.
 *
 * Lancement : dev/test package=amap file=RemindDistribution
 */
class RemindDistributionTest extends SubscriptionFixtureTest {

	const TEMPLATE_CUSTOM = "@structure vous écrit, @customer.\n@content\nÀ bientôt.\n@link";

	public function init(): void {

		parent::init();

		// L'AMAP voisine des points 7 et 8.
		$this->seedAmapBlank();

	}

	/**
	 * Point 1. L'e-mail tel que la passe le construit pour un adhérent, par le texte par défaut puis par
	 * un texte personnalisé : le point de retrait, le tableau du producteur et l'adresse de la date y
	 * sont une fois, dans l'ordre, et le nom saisi du point sort échappé en HTML, tel quel en texte brut.
	 */
	public function testTheMailCarriesThePointThenTheProducerTable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->turnOn($eStructureAmap, 2);

		$eCustomer = $this->member($eStructureAmap, 'Noé');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->setClock($this->before($eDistribution, 2));

		$recipients = RemindLib::getDistributionRecipients($this->configuration($eStructureAmap), $eDistribution);

		$this->assertTrue(isset($recipients[$eCustomer['id']]), 'l\'adhérent qui retire un panier est à prévenir');

		$eDistributionHome = $recipients[$eCustomer['id']];

		// Le nom porte ce qu'une saisie peut contenir. Il se pose sur la carte lue et non en base :
		// tous les tests du décor retrouvent son point par son nom, et rien ne s'écrit ici.
		$pointName = 'Salle <des> fêtes & préau';

		$eDistributionHome['cPointHome']->first()['name'] = $pointName;

		$url = \Lime::getUrl().HomeUi::urlDistribution($eStructureAmap, $this->getDeliveryDate($eDistribution));

		$line = $eProduct['name']." ×\u{00A0}1";

		// Le texte personnalisé se reconnait à ses propres mots, autour des deux blocs : sans eux, la
		// seconde passe resterait verte sur le texte par défaut.
		$customizes = [
			'le texte par défaut' => [new \mail\Customize(), [$pointName, $line, $url]],
			'un texte personnalisé' => [
				new \mail\Customize(['subject' => NULL, 'template' => self::TEMPLATE_CUSTOM]),
				['vous écrit, ', $pointName, $line, 'À bientôt.', $url]
			]
		];

		foreach($customizes as $label => [$eCustomize, $piecesText]) {

			[, $mailText, $mailHtml] = MailUi::getDistributionRemindMail($eDistributionHome, $eCustomize);

			$this->assertInOrderOnce($mailHtml, [encode($pointName), encode($eProduct['name']), '×&nbsp;1', encode($url)], $label.', en HTML');

			$this->assertEquals(0, substr_count($mailHtml, '<des>'), $label.' : le nom saisi du point ne sort pas en balise');
			$this->assertEquals(0, substr_count($mailHtml, '@content') + substr_count($mailHtml, '@link'), $label.' : les deux blocs sont posés, aucune variable ne reste');

			$this->assertInOrderOnce($mailText, $piecesText, $label.', en texte');

			$this->assertEquals(0, substr_count($mailText, '&amp;') + substr_count($mailText, '&lt;'), $label.' : le texte brut ne porte aucune entité');

		}

	}

	/**
	 * Points 2 et 3. La passe n'envoie rien avant le délai du réglage, écrit à chaque adhérent le jour où
	 * la distribution y entre, puis plus jamais pour elle, et une date annulée n'envoie rien.
	 */
	public function testADistributionLeavesOnceWhenItEntersTheWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->turnOn($eStructureAmap, 2);

		$eProducer = $this->producer($eContract);

		$eCustomerNoe = $this->member($eStructureAmap, 'Noé');
		$eCustomerLea = $this->member($eStructureAmap, 'Léa');

		$this->engage($eStructureAmap, $eContract, $eCustomerNoe, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomerLea, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);
		$eDistributionNext = $this->nth($cDistribution, 1);

		$this->write($eProducer, $eDistribution, [$this->contractProduct($eContract, $eProduct)['id'] => 'Carottes <nouvelles> & navets']);

		$this->setClock($this->before($eDistribution, 3));

		$this->assertEquals(0, $this->pass($eStructureAmap), 'trois jours avant, la distribution n\'est pas dans la fenêtre de deux jours');
		$this->assertEquals(NULL, $this->emailedAt($eDistribution), 'et elle n\'est pas réservée');

		$this->setClock($this->before($eDistribution, 2));

		$recipients = RemindLib::getDistributionRecipients($this->configuration($eStructureAmap), $eDistribution);

		$this->assertEquals([$eCustomerNoe['id'], $eCustomerLea['id']], array_keys($recipients), 'les deux adhérents qui retirent un panier sont à prévenir');

		// L'e-mail tel que la passe le construit : son contenu annoncé, échappé, et un seul lien d'arrêt.
		[$title, $text, $html] = MailUi::getDistributionRemindMail($recipients[$eCustomerNoe['id']], new \mail\Customize());

		$this->assertTrue(str_starts_with($title, str_replace('@date', '', MailUi::getCustomizeDefault(Configuration::CUSTOMIZE_REMIND_DISTRIBUTION)[0])), 'le titre nomme la distribution : '.$title);
		$this->assertEquals(1, substr_count($html, encode('Carottes <nouvelles> & navets')), 'l\'e-mail porte le contenu annoncé, échappé');
		$this->assertEquals(0, substr_count($html, '<nouvelles>'), 'aucune saisie du producteur ne sort en balise');
		$this->assertEquals(1, substr_count($text, 'Carottes <nouvelles> & navets'), 'le texte brut le porte tel qu\'il est écrit');
		$this->assertEquals(1, substr_count($html, '/rappels/arreter?key='.urlencode(RemindStopLib::getStopKey($eCustomerNoe))), 'le pied porte le lien d\'arrêt de Noé, une fois');
		$this->assertEquals(0, substr_count($html, urlencode(RemindStopLib::getStopKey($eCustomerLea))), 'et pas celui de Léa');

		$this->assertEquals(2, $this->pass($eStructureAmap), 'deux jours avant, un e-mail part à chacun');
		$this->assertTrue($this->emailedAt($eDistribution) !== NULL, 'la distribution est réservée');
		$this->assertEquals(NULL, $this->emailedAt($eDistributionNext), 'la suivante, hors de la fenêtre, ne l\'est pas');
		$this->assertEquals(0, $this->pass($eStructureAmap), 'un second passage n\'envoie rien');

		// Une minute plus tard : une réservation qui récrirait la même seconde ne toucherait aucune ligne
		// même sans la garde, MySQL ne comptant que les lignes qui changent.
		$this->setClock(new \DateTimeImmutable(\Clock::datetime())->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->assertFalse(DistributionLib::reserveDistributionEmail($eDistribution), 'une seconde réservation ne touche rien');

		// Une passe manquée se rattrape : la veille de la distribution suivante, elle part encore.
		$this->setClock($this->before($eDistributionNext, 1));

		$this->assertEquals(2, $this->pass($eStructureAmap), 'la veille, la distribution que la passe a manquée part');

		// Le bureau annule la troisième date : elle n'envoie rien.
		$eDistributionLast = $this->nth($cDistribution, 2);

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', ['ids' => [$eDistributionLast['id']]]), 'le bureau annule la date');

		$this->setClock($this->before($eDistributionLast, 2));

		$this->assertEquals(0, $this->pass($eStructureAmap), 'une distribution annulée n\'envoie rien');
		$this->assertEquals(NULL, $this->emailedAt($eDistributionLast), 'et n\'est pas réservée');

	}

	/**
	 * Point 4. Un adhérent reçoit l'e-mail pour un panier qu'il retire. Celui dont le panier est absent,
	 * celui qui a arrêté l'e-mail, une fiche sans adresse et une fiche désactivée ne reçoivent rien, et
	 * la date qui accueille un panier reporté le dit.
	 */
	public function testOnlyAMemberWhoPicksSomethingUpIsWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->turnOn($eStructureAmap, 2);

		$eDistribution = $this->nth($cDistribution, 0);
		$eDistributionHost = $this->nth($cDistribution, 1);

		$eCustomerNoe = $this->member($eStructureAmap, 'Noé');
		$eCustomerLea = $this->member($eStructureAmap, 'Léa');
		$eCustomerInes = $this->member($eStructureAmap, 'Inès');
		$eCustomerGone = $this->member($eStructureAmap, 'Dora');
		$eCustomerSilent = $this->customer($eStructureAmap, 'Abel');

		$eSubscriptionNoe = $this->engage($eStructureAmap, $eContract, $eCustomerNoe, $eProduct, $ePoint, $cDistribution);

		foreach([$eCustomerLea, $eCustomerInes, $eCustomerGone, $eCustomerSilent] as $eCustomer) {
			$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		}

		$this->setClock($this->before($eDistribution, 2));

		$this->assertEquals(
			[$eCustomerNoe['id'], $eCustomerLea['id'], $eCustomerInes['id'], $eCustomerGone['id']],
			$this->recipients($eStructureAmap, $eDistribution),
			'chaque adhérent joignable qui retire un panier est à prévenir, la fiche sans adresse ne l\'est pas'
		);

		$this->absent($eSubscriptionNoe, $eDistribution, $eDistributionHost);

		RemindStopLib::stop($eCustomerInes);

		// Sans build() : une fiche se désactive par le geste du bureau qui retire l'adhérent, éprouvé
		// dans CustomerRetire, et build() n'aurait à juger qu'une constante de l'énumération.
		\selling\Customer::model()->update($eCustomerGone, ['status' => \selling\Customer::INACTIVE]);

		$this->assertEquals([$eCustomerLea['id']], $this->recipients($eStructureAmap, $eDistribution), 'ni l\'absent, ni celle qui a arrêté l\'e-mail, ni la fiche désactivée ne sont à prévenir');
		$this->assertEquals(1, $this->pass($eStructureAmap), 'et la passe n\'écrit qu\'à Léa');

		// La carte de Noé pour la date quittée, rangée comme la passe la range : rien ne s'y retire.
		$eDistributionHome = SubscriptionDistributionLib::getHome(
			SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomerNoe),
			$this->getDeliveryDate($eDistribution),
			$eCustomerNoe
		);

		RemindLib::groupHomeByProducer($eDistributionHome);

		$this->assertFalse($eDistributionHome['picks'], 'la carte de l\'absent ne porte rien à retirer');

		RemindStopLib::resume($eCustomerInes);

		$this->assertEquals([$eCustomerLea['id'], $eCustomerInes['id']], $this->recipients($eStructureAmap, $eDistribution), 'l\'e-mail repris, Inès est de nouveau à prévenir');

		// La date qui accueille le panier reporté de Noé en sert deux.
		$recipients = RemindLib::getDistributionRecipients($this->configuration($eStructureAmap), $eDistributionHost);

		$this->assertTrue(isset($recipients[$eCustomerNoe['id']]), 'Noé est à prévenir pour la date qui accueille son panier');

		[, $text, $html] = MailUi::getDistributionRemindMail($recipients[$eCustomerNoe['id']], new \mail\Customize());

		$this->assertEquals(1, substr_count($html, '×&nbsp;2'), 'l\'e-mail sert deux paniers');
		$this->assertEquals(1, substr_count($text, encode($eProduct['name'])." ×\u{00A0}2"), 'le texte brut garde le produit et sa quantité sur une ligne');

	}

	/**
	 * Point 5. Une commande par date encore ouverte fait partir l'e-mail à qui n'a rien commandé ce
	 * jour-là, avec le lien qui y mène. Une fois les commandes closes, la carte retombe sur une autre
	 * date que celle que la passe a réservée : rien ne part.
	 */
	public function testAnOpenOrderIsWrittenUntilItCloses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistribution = $this->nth($cDistribution, 0);
		$eDistributionLast = $this->nth($cDistribution, 2);

		$date = $this->getDeliveryDate($eDistribution);

		$this->redate($eDistribution, $date);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionLast['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->turnOn($eStructureAmap, 3);

		$this->setClock($this->before($eDistribution, 3));

		$recipients = RemindLib::getDistributionRecipients($this->configuration($eStructureAmap), $eDistribution);

		$this->assertEquals([$eCustomer['id']], array_keys($recipients), 'la commande encore ouverte fait écrire à qui n\'a rien commandé');

		$eProducerHome = $recipients[$eCustomer['id']]['cPointHome']->first()['cProducerHome']->first();

		$this->assertEquals([$eSubscription['id']], $eProducerHome['cSubscriptionOrder']->getIds(), 'la commande se range sous son producteur');
		$this->assertTrue($eProducerHome['picks'], 'et compte pour quelque chose à faire ce jour-là');

		[, $text, $html] = MailUi::getDistributionRemindMail($recipients[$eCustomer['id']], new \mail\Customize());

		$url = \Lime::getUrl().SubscriptionUi::urlSubscription($eStructureAmap, $eSubscription).'#subscription-order-title';

		$this->assertEquals(1, substr_count($html, 'href="'.encode($url).'"'), 'l\'e-mail porte le lien vers la grille de la souscription');
		$this->assertEquals(1, substr_count($text, $url), 'le texte brut aussi');

		// Les commandes ferment la veille à midi (`redate()`) : une minute après, la date ne s'ouvre plus.
		$this->setClock(new \DateTimeImmutable($date)->modify('-1 day')->format('Y-m-d').' 12:01:00');

		$this->assertEquals([], $this->recipients($eStructureAmap, $eDistribution), 'les commandes closes, la carte rend une autre date et rien n\'est à écrire');
		$this->assertEquals(0, $this->pass($eStructureAmap), 'la passe réserve la distribution sans rien envoyer');
		$this->assertTrue($this->emailedAt($eDistribution) !== NULL, 'et ne la reprendra pas');

	}

	/**
	 * Point 6. D'une souscription partagée un jeudi sur deux, chacun ne reçoit l'e-mail que de ses
	 * jeudis : la carte se lit avec la fiche du destinataire.
	 */
	public function testAnAlternateShareWritesToWhoPicksUp(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->turnOn($eStructureAmap, 2);

		$eCustomerNoe = $this->member($eStructureAmap, 'Noé');
		$eCustomerLea = $this->member($eStructureAmap, 'Léa');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerNoe, $eProduct, $ePoint, $cDistribution);

		// Sans build() : il vérifierait que Léa est une fiche de l'AMAP et n'est pas le titulaire, ce
		// que le décor pose déjà, et le test éprouve l'e-mail du jeudi, pas la désignation, que
		// SubscriptionSecondPickup fait passer par doUpdateSecond.
		$eSubscription['customerSecond'] = $eCustomerLea;
		$eSubscription['secondPickup'] = Subscription::ALTERNATE;
		SubscriptionLib::update($eSubscription, ['customerSecond', 'secondPickup']);

		foreach([0 => [$eCustomerNoe['id']], 1 => [$eCustomerLea['id']]] as $position => $expected) {

			$eDistribution = $this->nth($cDistribution, $position);

			$this->setClock($this->before($eDistribution, 2));

			$this->assertEquals($expected, $this->recipients($eStructureAmap, $eDistribution), 'le jeudi '.($position + 1).' ne s\'écrit pas à qui retire le panier');

		}

	}

	/**
	 * Point 7. Le réglage nait vide et rien ne part ; la page l'écrit, le vide de nouveau, et refuse un
	 * nombre négatif. La passe d'une AMAP ne lit pas les distributions de sa voisine.
	 */
	public function testTheSettingIsEmptyByDefaultAndANeighbourIsNotRead(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->assertEquals(NULL, $this->configuration($eStructureAmap)['remindDistributionDays'], 'le réglage nait vide');

		$this->assertEquals(0, Configuration::model()
			->whereAmap($eStructureAmap)
			->whereRemindDistributionDays('!=', NULL)
			->count(), 'la passe ne retient pas une AMAP au réglage vide');

		$this->turnOn($eStructureAmap, 60);

		$this->assertEquals(60, $this->configuration($eStructureAmap)['remindDistributionDays'], 'la page écrit le délai');

		$this->connect(self::USER);

		$this->executePage('amap/configuration:doUpdateRemind', [
			'amap' => $eStructureAmap['id'],
			'remindDistributionDays' => '-1',
			'remindPaymentDays' => ''
		]);

		$this->assertEquals(60, $this->configuration($eStructureAmap)['remindDistributionDays'], 'un délai négatif est refusé');

		// L'AMAP voisine tient une saison aux mêmes semaines : ses dates ne sont pas celles de la passe.
		$eStructureOther = $this->getStructure($this->amapBlank);

		$this->configure($eStructureOther);

		$cDistributionOther = $this->season($eStructureOther, 3);

		if($this->assertDecorPresent($cDistributionOther->notEmpty(), 'l\'AMAP voisine a des distributions') === FALSE) {
			return;
		}

		$due = RemindLib::getDistributionDue($this->configuration($eStructureAmap))->getIds();

		$this->assertEquals($cDistribution->getIds(), $due, 'la fenêtre de soixante jours porte les trois dates de l\'AMAP');
		$this->assertEquals([], array_values(array_intersect($due, $cDistributionOther->getIds())), 'et aucune de sa voisine');

		$this->turnOn($eStructureAmap, NULL);

		$this->assertEquals(NULL, $this->configuration($eStructureAmap)['remindDistributionDays'], 'la page vide le délai, et l\'e-mail s\'éteint');

	}

	/**
	 * Point 8. Le lien de pied ouvre une page qui n'écrit rien ; ses deux boutons arrêtent et reprennent
	 * l'e-mail pour la fiche, une ligne au plus. Chaque bouton n'accepte que sa clé : ni celle d'un rappel
	 * par souscription, ni l'ancienne clé du contenu, ni une clé portée sur l'adresse d'une autre AMAP.
	 */
	public function testTheFooterLinkStopsAndResumesForOneMemberOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eStructureOther = $this->getStructure($this->amapBlank);

		$eCustomerNoe = $this->member($eStructureAmap, 'Noé');
		$eCustomerLea = $this->member($eStructureAmap, 'Léa');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerNoe, $eProduct, $ePoint, $cDistribution);

		$key = RemindStopLib::getStopKey($eCustomerNoe);
		$keyLea = RemindStopLib::getStopKey($eCustomerLea);
		$keyPayment = RemindLib::getUnsubscribeKey($eSubscription, $eCustomerNoe, 'remindPayment');
		$keyContent = RemindLib::getUnsubscribeKey($eSubscription, $eCustomerNoe, 'remindContent');

		$post = fn(string $action, \structure\Structure $eStructure, string $key) => $this->executePage('amap/subscription:'.$action, ['id' => $eStructure['id'], 'key' => $key]);

		// La page se lit sans connexion : l'adhérent l'ouvre depuis sa messagerie.
		\user\ConnectionLib::setOnline(new \user\User());

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/rappels/arreter', ['key' => $key]);

		$this->assertEquals($eCustomerNoe['id'], $data->eCustomerStop['id'], 'la clé désigne la fiche de Noé');
		$this->assertFalse($data->stopped, 'qui reçoit l\'e-mail');
		$this->assertEquals([], $this->stopped($eStructureAmap), 'ouvrir la page n\'écrit rien');

		// Les clés qui ne valent pas ici, sur la page comme sur les boutons.
		$this->assertTrue($this->viewData('amap/'.$eStructureAmap['id'].'/rappels/arreter', ['key' => $key.'0'])->eCustomerStop->empty(), 'une clé fausse ne désigne personne');
		$this->assertTrue($this->viewData('amap/'.$eStructureOther['id'].'/rappels/arreter', ['key' => $key])->eCustomerStop->empty(), 'la clé ne vaut pas sur l\'adresse d\'une autre AMAP');

		$dataContent = $this->viewData('amap/'.$eStructureAmap['id'].'/rappels/arreter', ['key' => $keyContent]);

		$this->assertTrue($dataContent->eCustomerStop->empty() and $dataContent->eSubscription->empty(), 'l\'ancien lien du contenu du panier ne vaut plus');

		foreach([
			'une clé fausse' => [$eStructureAmap, $key.'0'],
			'la clé portée sur une autre AMAP' => [$eStructureOther, $key],
			'la clé d\'un rappel par souscription' => [$eStructureAmap, $keyPayment],
			'l\'ancienne clé du contenu' => [$eStructureAmap, $keyContent]
		] as $label => [$eStructure, $keyRefused]) {

			$this->assertEquals(\NotExistsAction::class, $post('doStopDistribution', $eStructure, $keyRefused)[0], $label.' n\'arrête rien');
			$this->assertEquals(\NotExistsAction::class, $post('doResumeDistribution', $eStructure, $keyRefused)[0], $label.' ne reprend rien');

		}

		$this->assertEquals(\NotExistsAction::class, $post('doUnsubscribe', $eStructureAmap, $key)[0], 'la clé de l\'e-mail de la distribution n\'éteint aucun rappel par souscription');
		$this->assertEquals(\NotExistsAction::class, $post('doResubscribe', $eStructureAmap, $key)[0], 'et n\'en rallume aucun');
		$this->assertEquals(\NotExistsAction::class, $post('doUnsubscribe', $eStructureAmap, $keyContent)[0], 'l\'ancienne clé du contenu n\'éteint rien');

		$this->assertEquals([], $this->stopped($eStructureAmap), 'aucun de ces refus n\'a rien écrit');
		$this->assertTrue(RemindLib::getByUnsubscribeKey($eStructureAmap, $keyPayment)['remindPayment'], 'ni éteint le rappel des règlements');

		// Deux clics, ou deux onglets : une seule ligne.
		$this->assertEquals([\ViewAction::class, NULL], $post('doStopDistribution', $eStructureAmap, $key), 'le bouton arrête l\'e-mail');
		$this->assertEquals([\ViewAction::class, NULL], $post('doStopDistribution', $eStructureAmap, $key), 'un second clic passe sans lever');
		$this->assertEquals([$eCustomerNoe['id']], $this->stopped($eStructureAmap), 'une seule ligne, pour Noé seul');

		$this->assertTrue($this->viewData('amap/'.$eStructureAmap['id'].'/rappels/arreter', ['key' => $key])->stopped, 'rouverte, la page dit l\'e-mail arrêté');
		$this->assertFalse($this->viewData('amap/'.$eStructureAmap['id'].'/rappels/arreter', ['key' => $keyLea])->stopped, 'celle de Léa ne le dit pas');

		$this->assertEquals([\ViewAction::class, NULL], $post('doStopDistribution', $eStructureAmap, $keyLea), 'Léa arrête le sien');
		$this->assertEquals([$eCustomerNoe['id'], $eCustomerLea['id']], $this->stopped($eStructureAmap), 'chacun sa ligne');

		$this->assertEquals([\ViewAction::class, NULL], $post('doResumeDistribution', $eStructureAmap, $key), 'le bouton reprend l\'e-mail');
		$this->assertEquals([\ViewAction::class, NULL], $post('doResumeDistribution', $eStructureAmap, $key), 'un second clic passe sans lever');
		$this->assertEquals([$eCustomerLea['id']], $this->stopped($eStructureAmap), 'la ligne de Noé s\'en va, celle de Léa reste');

	}

	/**
	 * Point 9. La fusion de deux fiches porte l'arrêt sur la fiche conservée, une seule fois quand les
	 * deux avaient arrêté l'e-mail, et le lien de la fiche absorbée ne vaut plus.
	 */
	public function testAMergeKeepsOneStopAndTheAbsorbedLinkDies(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap] = $this->scene(1);

		$merge = function(\selling\Customer $eCustomerKept, \selling\Customer $eCustomerMerged): void {

			$fw = new \FailWatch();

			\selling\CustomerMergeLib::merge(
				\selling\CustomerLib::getById($eCustomerKept['id'], \selling\CustomerMergeLib::getSelection()),
				\selling\CustomerLib::getById($eCustomerMerged['id'], \selling\CustomerMergeLib::getSelection())
			);

			$this->assertTrue($fw->ok(), 'la fusion est refusée : '.json_encode($fw->get()));

		};

		// Seule la fiche absorbée avait arrêté l'e-mail : l'arrêt passe à la fiche conservée.
		$eCustomerKept = $this->member($eStructureAmap, 'Noé');
		$eCustomerMerged = $this->member($eStructureAmap, 'Noe');

		RemindStopLib::stop($eCustomerMerged);

		$keyMerged = RemindStopLib::getStopKey($eCustomerMerged);

		$merge($eCustomerKept, $eCustomerMerged);

		$this->assertEquals([$eCustomerKept['id']], $this->stopped($eStructureAmap), 'l\'arrêt de la fiche absorbée passe à la fiche conservée');

		\user\ConnectionLib::setOnline(new \user\User());

		$this->assertTrue(RemindStopLib::getByStopKey($eStructureAmap, $keyMerged)->empty(), 'le lien de la fiche absorbée ne vaut plus');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:doResumeDistribution', ['id' => $eStructureAmap['id'], 'key' => $keyMerged])[0], 'et ne reprend rien');
		$this->assertEquals([$eCustomerKept['id']], $this->stopped($eStructureAmap), 'l\'arrêt reste');
		$this->assertEquals($eCustomerKept['id'], RemindStopLib::getByStopKey($eStructureAmap, RemindStopLib::getStopKey($eCustomerKept))['id'], 'le lien de la fiche conservée vaut');

		// Les deux fiches avaient arrêté l'e-mail : une seule ligne reste, sans que la fusion lève.
		$this->connect(self::USER);

		$eCustomerDouble = $this->member($eStructureAmap, 'Noë');

		RemindStopLib::stop($eCustomerDouble);

		$merge($eCustomerKept, $eCustomerDouble);

		$this->assertEquals([$eCustomerKept['id']], $this->stopped($eStructureAmap), 'deux fiches arrêtées n\'en laissent qu\'une');

	}

	/**
	 * Les rappels éteints coupent la passe entière, délai réglé : c'est le cas qui compte, l'AMAP qui
	 * éteint la rubrique garde son délai pour le rallumage, et la requête de la passe filtre sur lui.
	 * Rallumés, la même distribution part : le témoin que la passe a bien de quoi envoyer.
	 */
	public function testTheRemindOffStopsTheWholePass(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->features($eStructureAmap, ['remind']);
		$this->turnOn($eStructureAmap, 2);

		$eCustomer = $this->member($eStructureAmap, 'Noé');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->setClock($this->before($eDistribution, 2));

		$this->features($eStructureAmap, []);

		$this->assertEquals(2, $this->configuration($eStructureAmap)['remindDistributionDays'], 'rappels éteints, le délai reste réglé');

		RemindLib::remindDistribution();

		$this->assertEquals(NULL, $this->emailedAt($eDistribution), 'rappels éteints, la passe réserve la distribution');

		$this->features($eStructureAmap, ['remind']);

		RemindLib::remindDistribution();

		$this->assertTrue($this->emailedAt($eDistribution) !== NULL, 'rappels rallumés, la passe ne part pas');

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

	/** Le délai de l'e-mail écrit par la page des rappels, ou vidé. */
	private function turnOn(\structure\Structure $eStructureAmap, ?int $days): void {

		$this->connect(self::USER);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateRemind', [
			'amap' => $eStructureAmap['id'],
			'remindDistributionDays' => (string)$days,
			'remindPaymentDays' => ''
		]), 'le réglage de l\'e-mail s\'enregistre');

		$this->forgetSeed();

		$this->connect($this->userProducer);

	}

	/** Un adhérent joignable, dont l'adresse ne fait partir aucun e-mail en dev. */
	private function member(\structure\Structure $eStructureAmap, string $firstName): \selling\Customer {

		$eCustomer = $this->customer($eStructureAmap, $firstName);

		$fw = new \FailWatch();

		$eCustomer->build(['email'], ['email' => 'zztest-remind-'.uniqid().'@example.org'], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adresse de '.$firstName.' refusée : '.json_encode($fw->get())));

		\selling\CustomerLib::update($eCustomer, ['email']);

		return $eCustomer;

	}

	private function contractProduct(Contract $eContract, \product\Product $eProduct): ContractProduct {

		return ContractProduct::model()
			->select(['id'])
			->whereContract($eContract)
			->whereProduct($eProduct)
			->get();

	}

	/** Le contenu de la date écrit par le panneau du producteur. */
	private function write(Producer $eProducer, Distribution $eDistribution, array $content): void {

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/index:doContent', [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id'],
			'content' => $content
		]), 'le contenu s\'écrit');

	}

	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => (string)$eDistributionHost['id']]);

	}

	/** L'heure de la passe, ce nombre de jours avant la distribution. */
	private function before(Distribution $eDistribution, int $days): string {
		return new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('-'.$days.' days')->format('Y-m-d').' 07:15:00';
	}

	/** La configuration telle que `RemindLib::remindDistribution()` la lit. */
	private function configuration(\structure\Structure $eStructureAmap): Configuration {

		return Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'remindDistributionDays'])
			->whereAmap($eStructureAmap)
			->get();

	}

	/**
	 * La passe pour l'AMAP du décor, telle que `RemindLib::remindDistribution()` l'appelle : celle-ci
	 * parcourt toutes les AMAP de la base de dev.
	 */
	private function pass(\structure\Structure $eStructureAmap): int {
		return RemindLib::remindDistributionByAmap($this->configuration($eStructureAmap));
	}

	/** @return list<int> les fiches à qui la passe écrirait pour cette distribution */
	private function recipients(\structure\Structure $eStructureAmap, Distribution $eDistribution): array {
		return array_keys(RemindLib::getDistributionRecipients($this->configuration($eStructureAmap), $eDistribution));
	}

	private function emailedAt(Distribution $eDistribution): ?string {

		return Distribution::model()
			->whereId($eDistribution)
			->getValue('distributionEmailedAt');

	}

	/** @return list<int> les fiches de l'AMAP qui ont arrêté l'e-mail, dans l'ordre où elles l'ont fait */
	private function stopped(\structure\Structure $eStructureAmap): array {

		return RemindStop::model()
			->select(['id', 'customer'])
			->whereAmap($eStructureAmap)
			->sort('id')
			->getCollection()
			->getColumnCollection('customer')
			->getIds();

	}

	/** Chaque morceau est présent une seule fois, et dans l'ordre donné. */
	private function assertInOrderOnce(string $content, array $pieces, string $label): void {

		$position = 0;

		foreach($pieces as $piece) {

			$this->assertEquals(1, substr_count($content, $piece), $label.' : « '.$piece.' » y est une fois');

			$found = strpos($content, $piece, $position);

			$this->assertTrue($found !== FALSE, $label.' : « '.$piece.' » vient à sa place');

			$position = ($found === FALSE) ? $position : $found;

		}

	}

}
?>
