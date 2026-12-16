<?php
namespace quotation;

/**
 * L'envoi du relevé d'une collecte aux fermes du réseau, le mot qui l'accompagne et la région de
 * comparaison.
 *
 * Ce qui s'y prouve :
 * 1. le relevé part aux fermes rattachées qui alimentent le groupe et aux réponses sans compte,
 *    une fois par boîte, jamais à une invitation, jamais deux fois pour une même collecte ;
 * 2. un envoi interrompu se complète vers les seules adresses qui manquent, puis se refuse, et il
 *    ferme le mot de la collecte ; coupé après son dernier message, sa reprise ferme la collecte et
 *    efface les réponses des fermes hors réseau ;
 * 3. un envoi compte pour la collecte qu'il porte, et pour elle seule ;
 * 4. une ligne d'envoi du relevé n'est ni une demande ni une relance, et n'entre pas dans la frise ;
 * 5. un relevé qui ne publie rien ne part pas, et un envoi en cours refuse le second clic ;
 * 6. le mot dans le pied de la fiche selon le droit et l'état, et le geste qui porte l'envoi ;
 * 7. le mot, sa date, son auteur, et sa fermeture une fois le relevé parti ;
 * 8. la région, bornée aux régions lues, et les noms des documents ;
 * 9. les circuits que propose le téléchargement d'une collecte ;
 * 10. les routes du lot selon le droit ;
 * 11. le document de la vente directe compte ses seuls producteurs ;
 * 12. le relevé « Les deux » d'un groupe porte la fourchette sous chaque prix, le relevé national
 *     non, et aucun relevé ne l'imprime quand ses bornes sont égales au centime.
 *
 * Décor : `CommunityDecorTest`. Ses deux fermes qui contribuent partagent une adresse, et sa
 * troisième ne contribue pas : le réseau compte donc une seule boîte de ferme.
 *
 * ⚠️ **Le document se rend hors de la transaction.** `PdfLib::buildCommunity()` passe par le
 * navigateur sans tête, qui interroge le site sur sa propre connexion : il ne voit ni la collecte
 * ni les prix gelés par la méthode, et sa page retombe alors sur le relevé du réseau, qui est
 * vide. Le document joint n'est donc pas lu ici : ce qui s'éprouve, c'est qui reçoit quoi. Aucun
 * message n'est délivré, les adresses sont en example.org et `SendLib` n'écrit en dev qu'à
 * `MailSetting::$devSendOnly`.
 *
 * ⚠️ **Les prix d'une collecte terminée sont des prix gelés**, écrits par `CollectPriceLib::
 * freezeCollect()`, que le test appelle directement : `CollectLib::freeze()` gèlerait toutes les
 * collectes de la base, que vingt fenêtres partagent.
 *
 * ⚠️ **La libération du verrou quand l'envoi lève n'a pas de test** : aucune entrée du produit ne
 * fait lever le rendu sans casser plus que l'envoi. Le verrou rendu après un envoi et après un
 * refus, si.
 *
 * Lancement : dev/test package=quotation file=CommunityReport
 */
class CommunityReportTest extends CommunityDecorTest {

	const EMAIL_PREFIX = 'zztest.diffusion';

	/** Le chemin que `quotation\PdfLib` demande au navigateur sans tête, et que la signature couvre. */
	const PATH_DOCUMENT = '/quotation/pdf:community';

	/** L'adresse que les fermes du décor partagent. */
	const EMAIL_PRODUCER = 'zztest.entree@example.org';

	/** La date de l'arrêté courant du réseau, qui n'est pas celle d'une collecte. */
	private function getDate(): string {
		return new \DateTime(\Clock::date())->modify('-'.QuotationSetting::REFERENCE_DELAY.' day')->format('Y-m-d');
	}

	private function getLock(Collect $eCollect): string {
		return 'quotation-report-'.$eCollect['id'];
	}

	private function email(string $identity): string {
		return self::EMAIL_PREFIX.'.'.$identity.'@example.org';
	}

	/**
	 * Une collecte terminée, l'état où le relevé s'envoie.
	 *
	 * L'échéance se pose à demain, `build()` refusant une échéance passée, et la clôture se fait
	 * ensuite à la main : c'est le chemin qu'un réseau emprunte quand il termine avant la date.
	 */
	private function seedClosedCollect(string $name = 'zzTest collecte relevé'): Collect {

		$eCollect = $this->seedCollect(new \DateTime(\Clock::date())->modify('+1 day')->format('Y-m-d'), TRUE, $name);

		CollectLib::close($eCollect);

		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

	}

	/**
	 * Les prix gelés d'une collecte, sur une cotation de base.
	 */
	private function freeze(Collect $eCollect, array $types = [Reference::PRIVATE]): void {

		$eQuotation = $this->getQuotationBaseActive();

		$result = ['n' => 5, 'price' => 3.0, 'median' => 3.0, 'min' => 2.0, 'max' => 4.0, 'lowest' => 1.0, 'highest' => 6.0];

		$eQuotation['resultPrivate'] = in_array(Reference::PRIVATE, $types, TRUE) ? $result : NULL;
		$eQuotation['resultPro'] = in_array(Reference::PRO, $types, TRUE) ? $result : NULL;

		CollectPriceLib::freezeCollect($eCollect, [(string)$eCollect['community']['id'] => [Reference::ALL => new \Collection([$eQuotation['id'] => $eQuotation])]], FALSE);

	}

	private function freezeOutside(Collect $eCollect): void {

		$eQuotation = $this->getQuotationBaseActive();

		$eQuotation['resultPrivate'] = ['n' => 5, 'price' => 3.0, 'median' => 3.0, 'min' => 2.0, 'max' => 4.0, 'lowest' => 1.0, 'highest' => 6.0];
		$eQuotation['resultPro'] = NULL;

		CollectPriceLib::freezeCollect($eCollect, [(string)$eCollect['community']['id'] => [Reference::ALL => new \Collection([$eQuotation['id'] => $eQuotation])]], TRUE);

	}

	private function seedResponse(string $identity, string $email = ''): Response {

		$eResponse = new Response([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest diffusion '.$identity,
			'email' => ($email === '') ? $this->email($identity) : $email,
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponse);

		return $eResponse;

	}

	private function seedMail(string $type, string $email, Collect $eCollect = new Collect(), ?string $createdAt = NULL): void {

		CommunityMailLib::create(new CommunityMail([
			'community' => $this->eStructureNetwork,
			'collect' => $eCollect,
			'type' => $type,
			'email' => $email,
			'date' => $eCollect->empty() ? NULL : $eCollect->getValuationDate(),
			'createdAt' => $createdAt ?? \Clock::datetime(),
		]));

	}

	/**
	 * La page que le navigateur sans tête ouvre pour rendre le document du groupe.
	 *
	 * ⚠️ `callRoute()` ne la trouve pas : une adresse `package/page:action` ne figure pas dans la table
	 * des routes déclarées, le cadriciel la résout par `Page::getIndexPages()`, qui est privée.
	 *
	 * La requête se signe comme le produit la signe, et `REQUEST_URI` se pose avec : depuis que le
	 * contrôle porte sur le chemin et les arguments demandés (`Lime::verifyRemote()`), poser la seule
	 * clé dans `$_GET` ne suffit plus à ouvrir la route.
	 */
	private function callDocument(array $get): \stdClass {

		$url = \Lime::signRemote('selling', self::PATH_DOCUMENT.'?'.http_build_query($get));

		parse_str(parse_url($url, PHP_URL_QUERY), $get);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$requestUriInitial = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = $url;

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		[$_GET, $_REQUEST] = [$get, $get];

		$data = new \stdClass();

		try {
			\Page::execute([new \ReflectionMethod(\Page::class, 'getIndexPages')->invoke(NULL, 'quotation/pdf:community')], $data);
			$data->action = 'aucune action';
		} catch(\Action $action) {
			$data->action = get_class($action);
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);

			if($requestUriInitial === NULL) {
				unset($_SERVER['REQUEST_URI']);
			} else {
				$_SERVER['REQUEST_URI'] = $requestUriInitial;
			}

			$this->forgetMemoization();
		}

		return $data;

	}

	private function seedRespondent(string $date, array $values): void {

		// L'arrêté est seul à écrire cette table : aucun Lib ne pose un répondant hors du calcul de la nuit.
		$eRespondent = new Respondent($values + [
			'structure' => new \structure\Structure(),
			'response' => new Response(),
			'date' => $date,
			'level' => Reference::COMMUNITY,
			'area' => (string)$this->eStructureNetwork['id'],
			'organic' => NULL,
			'quotations' => [],
		]);

		Respondent::model()->insert($eRespondent);

	}

	private function getReport(Collect $eCollect): array {
		return CommunityLib::getReport($this->eStructureNetwork, $eCollect);
	}

	private function getReportEmails(): array {

		$emails = CommunityMail::model()
			->select(['email'])
			->whereCommunity($this->eStructureNetwork)
			->whereType(CommunityMail::REPORT)
			->getCollection()
			->getColumn('email');

		return $this->sorted($emails);

	}

	/** Une `FailAction` porte un `FailWatch`, ou le nom seul quand elle est levée en dehors (`main\Pdf::fileLocked`). */
	private function getFailName(\FailAction $action): string {

		$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		return is_string($fail) ? $fail : $fail->format()[0][0];

	}

	/** L'envoi par l'administrateur, qui rend le nom du refus ou NULL. */
	private function send(Collect $eCollect): ?string {

		\user\ConnectionLib::setOnline($this->eUserAdmin);

		try {
			CommunityLib::sendReport($this->eStructureNetwork, $eCollect);
			return NULL;
		} catch(\FailAction $action) {
			return $this->getFailName($action);
		} finally {
			\user\ConnectionLib::setOnline($this->eUserInitial);
		}

	}

	/**
	 * 1. Les destinataires.
	 */
	public function testRecipients(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$this->seedResponse('reponse');
		$this->seedResponse('doublon', 'ZZTest.Entree@example.org');
		$this->seedResponse('servie');

		InvitationLib::create(new Invitation(['community' => $this->eStructureNetwork, 'email' => $this->email('invitee')]));

		$cStructure = CommunityLib::getMembers($this->eStructureNetwork);

		$this->assertEquals(
			[FALSE, TRUE, TRUE],
			$this->sorted($cStructure->getColumn('contributes')),
			'le décor porte deux fermes qui contribuent et une qui ne contribue pas'
		);

		$cStructure[999901] = new \structure\Structure(['id' => 999901, 'legalEmail' => NULL, 'contributes' => TRUE]);

		$reported = CommunityMailLib::getReported($this->eStructureNetwork, $eCollect);
		$this->assertEquals([], $reported, 'rien n\'est encore parti');

		$reported[CommunityMailLib::getEmailKey($this->email('servie'))] = ['reportedAt' => \Clock::datetime()];

		$recipients = CommunityLib::getReportRecipients($this->eStructureNetwork, $cStructure, ResponseLib::getByCommunity($this->eStructureNetwork), $reported);

		$this->assertEquals(
			[$this->email('reponse'), self::EMAIL_PRODUCER],
			$this->sorted(array_map(fn(array $message) => CommunityMailLib::getEmailKey($message['email']), $recipients)),
			'une réponse, et la boîte des fermes une fois ; ni la ferme sans adresse, ni l\'adresse servie, ni l\'invitation'
		);

	}

	/**
	 * 2. Un envoi interrompu, puis complété.
	 */
	public function testSendInterruptedThenCompleted(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$this->freeze($eCollect);

		foreach(['a', 'b'] as $identity) {
			$this->seedResponse($identity);
		}

		$this->seedMail(CommunityMail::REPORT, $this->email('b'), $eCollect);

		CollectLib::fillPublished($eCollect);
		$report = $this->getReport($eCollect);

		$this->assertEquals([TRUE, 2, 1], [$eCollect['published'], $report['remaining'], $report['sent']], 'interrompu après une adresse, l\'envoi en garde deux : une réponse et la boîte des fermes');

		$this->assertEquals(NULL, $this->send($eCollect), 'l\'envoi complète sans refus');

		$this->assertEquals(
			$this->sorted([self::EMAIL_PRODUCER, $this->email('a'), $this->email('b')]),
			$this->getReportEmails(),
			'une ligne par adresse, aucune en double'
		);

		$dates = CommunityMail::model()
			->select(['date'])
			->whereCommunity($this->eStructureNetwork)
			->whereType(CommunityMail::REPORT)
			->getCollection()
			->getColumn('date');

		$this->assertEquals([$eCollect->getValuationDate()], array_values(array_unique($dates)), 'chaque ligne porte la date de valorisation de la collecte');

		$report = $this->getReport($eCollect);

		$this->assertEquals([0, 3], [$report['remaining'], $report['sent']], 'plus rien à envoyer, trois boîtes servies');
		$this->assertEquals(\Clock::date(), mb_substr($report['sentAt'], 0, 10), 'le badge date l\'envoi du jour');

		$eCollectReread = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);
		CollectLib::fillPublished($eCollectReread);

		$this->assertTrue($eCollectReread->isReported(), 'la collecte porte la date de son envoi');
		$this->assertFalse($eCollectReread->acceptWord(), 'et son mot ne se corrige plus');

		$this->assertEquals('CommunityMail::reportSent', $this->send($eCollect), 'le geste suivant est refusé');
		$this->assertEquals(3, count($this->getReportEmails()), 'et n\'écrit rien');

		$this->assertFalse(\Cache::redis()->get($this->getLock($eCollect)), 'le verrou est rendu');

		$this->seedResponse('nouvelle');

		$report = $this->getReport($eCollect);

		$this->assertEquals([1, 3], [$report['remaining'], $report['sent']], 'une réponse venue après l\'envoi attend le relevé');

		$this->assertEquals(NULL, $this->send($eCollect), 'l\'envoi part à la seule nouvelle venue');
		$this->assertEquals(4, count($this->getReportEmails()), 'une ligne de plus, aucune en double');

	}

	/**
	 * 2. Un envoi coupé après son dernier message, avant de marquer la collecte.
	 */
	public function testSendCutAfterTheLastMail(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$this->freeze($eCollect);

		$this->seedResponse('a');

		$eQuotation = $this->getQuotationBaseActive();

		// Des réponses de fermes hors réseau copiées au gel, sans passer par le détail du jour : le
		// décor n'a pas de ferme qui partage ses prix avec la mercuriale générale.
		$cReferenceDaily = new \Collection();

		foreach([3.0, 4.0] as $price) {
			$cReferenceDaily[] = new ReferenceDaily([
				'structure' => new \structure\Structure(),
				'response' => new Response(),
				'quotation' => $eQuotation,
				'type' => ReferenceDaily::PRIVATE,
				'level' => ReferenceDaily::DEPARTMENT,
				'area' => '69',
				'organic' => NULL,
				'active' => TRUE,
				'productPrice' => $price,
			]);
		}

		CollectDailyLib::freezeCollect($eCollect, $cReferenceDaily);

		// Chaque boîte a reçu son message, et la transaction qui marque l'envoi n'a pas eu lieu.
		$this->seedMail(CommunityMail::REPORT, self::EMAIL_PRODUCER, $eCollect);
		$this->seedMail(CommunityMail::REPORT, $this->email('a'), $eCollect);

		$countOutside = fn() => CollectDaily::model()
			->whereCollect($eCollect)
			->whereLevel(CollectDaily::DEPARTMENT)
			->count();

		$this->assertEquals(0, $this->getReport($eCollect)['remaining'], 'plus aucune adresse n\'attend le relevé');
		$this->assertFalse(CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id'])->isReported(), 'mais la collecte n\'est pas marquée');
		$this->assertEquals(2, $countOutside(), 'et garde les réponses des fermes hors réseau');

		$this->assertEquals('CommunityMail::reportSent', $this->send($eCollect), 'la reprise n\'a rien à envoyer');
		$this->assertEquals(2, count($this->getReportEmails()), 'et n\'écrit aucun message');

		$this->assertTrue(CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id'])->isReported(), 'elle marque la collecte');
		$this->assertEquals(0, $countOutside(), 'et efface les réponses des fermes hors réseau');

	}

	/**
	 * 2. Une collecte sans destinataire, à laquelle rien n'est parti, n'est pas marquée envoyée.
	 */
	public function testSendWithoutRecipients(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$this->freeze($eCollect);

		$eQuotation = $this->getQuotationBaseActive();

		CollectDailyLib::freezeCollect($eCollect, new \Collection([
			new ReferenceDaily([
				'structure' => new \structure\Structure(),
				'response' => new Response(),
				'quotation' => $eQuotation,
				'type' => ReferenceDaily::PRIVATE,
				'level' => ReferenceDaily::DEPARTMENT,
				'area' => '69',
				'organic' => NULL,
				'active' => TRUE,
				'productPrice' => 3.0,
			]),
		]));

		foreach($this->producers as $eStructureProducer) {
			$this->seedAffiliation($eStructureProducer, FALSE);
		}

		$this->assertEquals(0, $this->getReport($eCollect)['remaining'], 'aucune ferme ne contribue et personne n\'a répondu : aucune adresse');

		$this->assertEquals('CommunityMail::reportSent', $this->send($eCollect), 'l\'envoi n\'a rien à faire partir');
		$this->assertEquals([], $this->getReportEmails(), 'et n\'écrit aucun message');

		$this->assertFalse(CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id'])->isReported(), 'rien n\'étant parti, la collecte n\'est pas marquée');
		$this->assertEquals(1, CollectDaily::model()->whereCollect($eCollect)->whereLevel(CollectDaily::DEPARTMENT)->count(), 'et garde les réponses des fermes hors réseau');

	}

	/**
	 * 3. Un envoi compte pour la collecte qu'il porte, et pour elle seule.
	 */
	public function testReportScope(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollectFirst = $this->seedClosedCollect('zzTest collecte une');
		$eCollectSecond = $this->seedClosedCollect('zzTest collecte deux');

		$this->seedMail(CommunityMail::REPORT, $this->email('une'), $eCollectFirst);
		$this->seedMail(CommunityMail::REPORT, $this->email('deux'), $eCollectSecond);
		$this->seedMail(CommunityMail::REMINDER, $this->email('relance'), $eCollectFirst);

		// Les envois du relevé du réseau, d'avant les collectes, ne portent aucune collecte.
		$this->seedMail(CommunityMail::REPORT, $this->email('reseau'));

		$this->assertEquals(
			[$this->email('une')],
			array_keys(CommunityMailLib::getReported($this->eStructureNetwork, $eCollectFirst)),
			'seul l\'envoi de cette collecte compte, jamais une relance ni un envoi sans collecte'
		);

		$this->assertEquals(
			[$this->email('deux')],
			array_keys(CommunityMailLib::getReported($this->eStructureNetwork, $eCollectSecond)),
			'et l\'envoi de l\'autre collecte compte pour elle'
		);

	}

	/**
	 * 4. Un envoi du relevé n'est ni une demande ni une relance.
	 */
	public function testReportIsNotAReminder(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$this->seedMail(CommunityMail::REPORT, $this->email('envoi'), $eCollect);

		$this->assertEquals([], CommunityMailLib::getRecent($this->eStructureNetwork), 'une adresse qui a reçu le relevé reste relançable');

		$this->seedMail(CommunityMail::REMINDER, $this->email('envoi'), $eCollect);

		$this->assertEquals([$this->email('envoi')], array_keys(CommunityMailLib::getRecent($this->eStructureNetwork)), 'la relance, elle, compte');

	}

	/**
	 * Le mail du relevé livre un document et ne demande rien : ni bouton, ni lien, ni phrase qui
	 * renverrait la ferme sur ses prix (retiré le 18/11/2026). Le relevé part quand sa collecte est
	 * terminée, et une ferme qui le reçoit n'a plus de prix à donner pour lui.
	 */
	public function testReportMailHasNoLink(): void {

		$eCollect = new Collect(['name' => 'zzTest collecte', 'word' => NULL]);

		[$subject, $text, $html] = new MailUi()->getCommunityReportMail($this->eStructureNetwork, $eCollect, $this->getDate());

		$this->assertTrue(str_contains($html, encode($this->eStructureNetwork['name'])), 'le témoin : le relevé est bien adressé au nom du réseau');
		$this->assertFalse(str_contains($html, '<a '), 'aucun lien dans l\'e-mail');
		$this->assertFalse(str_contains($html.$text, s("Mettre à jour mes prix")), 'ni le bouton qui menait aux prix de la ferme');
		$this->assertFalse(str_contains($html.$text, 'ci-dessous'), 'ni la phrase qui l\'annonçait');

	}

	/**
	 * Le relevé part sur la variante que la collecte retient : une collecte dont seule la variante
	 * avec les fermes hors réseau publie n'envoie rien tant qu'elle ne les prend pas.
	 */
	public function testSendFollowsTheOutsideSetting(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		CollectLib::fillPublished($eCollect);

		$this->assertFalse($eCollect->acceptSendReport(), 'avant le gel, rien ne part');

		// Sans passer par le gel, qui attendrait un arrêté : seul l'état de la collecte est éprouvé ici.
		$eCollect['answered'] = 3;
		$eCollect['outside'] = FALSE;

		$this->freezeOutside($eCollect);

		CollectLib::fillPublished($eCollect);

		$this->assertFalse($eCollect['published'], 'sans les fermes hors réseau, rien n\'est publié');
		$this->assertFalse($eCollect->acceptSendReport(), 'et rien ne part');

		$eCollect['outside'] = TRUE;

		CollectLib::fillPublished($eCollect);

		$this->assertTrue($eCollect->acceptSendReport(), 'les prendre ouvre l\'envoi');

	}

	/**
	 * 5. Les deux refus qui n'écrivent rien.
	 */
	public function testSendRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$this->seedResponse('vide');

		CollectLib::fillPublished($eCollect);

		$this->assertFalse($eCollect['published'], 'le relevé de la collecte ne publie rien');
		$this->assertEquals('CommunityMail::reportEmpty', $this->send($eCollect), 'et ne part donc pas');
		$this->assertEquals([], $this->getReportEmails(), 'sans rien écrire');
		$this->assertFalse(\Cache::redis()->get($this->getLock($eCollect)), 'le verrou est rendu après un refus');

		$this->freeze($eCollect);

		\Cache::redis()->add($this->getLock($eCollect), 1, 60);

		try {
			$this->assertEquals('CommunityMail::reportLocked', $this->send($eCollect), 'un envoi en cours refuse le second clic');
			$this->assertEquals([], $this->getReportEmails(), 'sans rien écrire');
		} finally {
			\Cache::redis()->delete($this->getLock($eCollect));
		}

	}

	/**
	 * 6. Le mot dans le pied de la fiche et le geste d'envoi, selon l'état de la collecte.
	 *
	 * Le droit ne se repose pas ici : la page de la collecte est gardée par `canManage` sur sa
	 * route (`page/community.p.php`, `/groupe/{id}/releves-de-prix/collecte/{collect}`), donc un
	 * membre simple n'atteint ni la carte ni les gestes.
	 */
	public function testWordCard(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$ui = new CollectUi();
		$eCollect = $this->seedClosedCollect();

		$this->freeze($eCollect);

		CollectLib::fillPublished($eCollect);

		$reportPending = ['remaining' => 3, 'sent' => 0, 'sentAt' => NULL];
		$reportDone = ['remaining' => 0, 'sent' => 3, 'sentAt' => '2026-09-12 10:00:00'];

		$eCollect['report'] = $reportPending;

		$this->assertEquals('', $ui->getWord($eCollect, $reportPending), 'sans mot, le pied ne porte rien de plus');

		$discs = $ui->getSettingsDiscs($this->eStructureNetwork, $eCollect);

		$this->assertTrue(str_contains($discs, encode('community:updateWord?id='.$this->eStructureNetwork['id'].'&collect='.$eCollect['id'])), 'c\'est le geste qui porte alors le mot, et son lien porte la collecte');

		$eCollect['word'] = "Bonne saison\n<à tous>";
		$eCollect['wordAt'] = '2026-09-11 09:00:00';
		$eCollect['wordBy'] = $this->eUserAdmin;

		$h = $ui->getWord($eCollect, $reportPending);

		$this->assertTrue(str_contains($h, 'Bonne saison<br />') and str_contains($h, '&lt;à tous&gt;'), 'le mot s\'y lit, échappé');
		$this->assertFalse(str_contains(implode('', $ui->getPageDoors($this->eStructureNetwork, $eCollect)), 'updateWord'), 'le geste n\'est pas dans la rangée de la tête');

		$this->assertTrue(str_contains($ui->getSettingsDiscs($this->eStructureNetwork, $eCollect), 'community:updateWord'), 'un mot écrit se modifie');

		$eCollect['reportedAt'] = '2026-09-12 10:00:00';

		$this->assertFalse(str_contains($ui->getSettingsDiscs($this->eStructureNetwork, $eCollect), 'updateWord'), 'une fois le relevé parti, le mot ne se corrige plus');

		// Le geste d'envoi vit dans les portes de la page, et non dans les disques de la fiche.
		$eCollectOpen = $this->seedCollect(new \DateTime(\Clock::date())->modify('+1 day')->format('Y-m-d'), TRUE, 'zzTest collecte ouverte');
		$eCollectOpen['remindable'] = 0;
		$eCollectOpen['report'] = CommunityLib::getReport($this->eStructureNetwork, $eCollectOpen);
		CollectLib::fillPublished($eCollectOpen);

		$this->assertFalse(str_contains(implode('', $ui->getPageDoors($this->eStructureNetwork, $eCollectOpen)), 'sendReport'), 'une collecte ouverte n\'offre pas l\'envoi du relevé');

		$eCollectClosed = $this->seedClosedCollect('zzTest collecte portes');

		$this->freeze($eCollectClosed);
		CollectLib::fillPublished($eCollectClosed);
		$eCollectClosed['report'] = CommunityLib::getReport($this->eStructureNetwork, $eCollectClosed);

		$h = implode('', $ui->getPageDoors($this->eStructureNetwork, $eCollectClosed));

		$this->assertTrue(str_contains($h, 'community:sendReport?id='.$this->eStructureNetwork['id'].'&amp;collect='.$eCollectClosed['id']), 'une collecte terminée l\'offre, par la fenêtre de confirmation');
		$this->assertFalse(str_contains($h, 'data-confirm'), 'et non par le confirm() du navigateur');

		// Le panneau montre l'e-mail envoyé : la page lui pose le réseau et la communauté, comme ici.
		$eCollectClosed = CommunityMailLib::getCustomizeExample($this->eStructureNetwork, \structure\CommunityLib::getByStructure($this->eStructureNetwork), $eCollectClosed);

		$panel = $ui->sendReport($this->eStructureNetwork, $eCollectClosed, 3, new \mail\Customize());

		$this->assertTrue(str_contains($panel->body, 'data-ajax="/quotation/community:doSendReport" post-id="'.$this->eStructureNetwork['id'].'" post-collect="'.$eCollectClosed['id'].'"'), 'le bouton de la fenêtre envoie');
		$this->assertTrue(str_contains($panel->body, 'onclick="Lime.Panel.closeLast()"'), 'à côté d\'Annuler');

		$eCollectWord = (clone $eCollectClosed)->merge(['word' => 'zzTest mot du réseau']);

		$this->assertDiffer($panel->body, $ui->sendReport($this->eStructureNetwork, $eCollectWord, 3, new \mail\Customize())->body, 'et le mot s\'annonce quand la collecte en porte un');

		$this->assertEquals(
			CommunityLib::getReport($this->eStructureNetwork, $eCollectClosed)['remaining'],
			CommunityLib::countReportRecipients($this->eStructureNetwork, $eCollectClosed),
			'la fenêtre compte les mêmes fermes que le bouton'
		);

	}

	/**
	 * 7. Le mot.
	 */
	public function testWord(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$this->freeze($eCollect);

		CollectLib::fillPublished($eCollect);

		\user\ConnectionLib::setOnline($this->eUserAdmin);

		try {

			CollectLib::updateWord($eCollect, ['word' => "Première ligne\nSeconde"]);

			$eCollectReread = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

			$this->assertEquals("Première ligne\nSeconde", $eCollectReread['word'], 'le mot s\'enregistre tel qu\'écrit');
			$this->assertEquals($this->eUserAdmin['id'], $eCollectReread['wordBy']['id'], 'signé de qui l\'a écrit');
			$this->assertEquals(\Clock::date(), mb_substr($eCollectReread['wordAt'], 0, 10), 'et daté');

			$refused = NULL;

			try {
				CollectLib::updateWord($eCollect, ['word' => str_repeat('a', Collect::model()->getPropertyRange('word')[1] + 1)]);
			} catch(\FailAction $action) {
				$refused = $this->getFailName($action);
			}

			$this->assertEquals('Collect::word.check', $refused, 'un mot trop long est refusé');
			$this->assertEquals("Première ligne\nSeconde", CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id'])['word'], 'et le mot précédent reste');

			CollectLib::updateWord($eCollect, ['word' => '']);

			$this->assertEquals(NULL, CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id'])['word'], 'un mot vidé n\'existe plus');

			CollectLib::markReported($eCollect);

			$refusedReported = FALSE;

			try {
				CollectLib::updateWord($eCollect, ['word' => 'Après coup']);
			} catch(\NotExpectedAction) {
				$refusedReported = TRUE;
			}

			$this->assertTrue($refusedReported, 'le relevé parti, le mot ne s\'écrit plus');

		} finally {
			\user\ConnectionLib::setOnline($this->eUserInitial);
		}

	}

	/**
	 * 8. La région et les documents.
	 */
	public function testRegion(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		foreach([
			['RHA', TRUE],
			['', TRUE],
			['OM', FALSE],
			['XXX', FALSE],
			// Plus long que les 255 caractères du text8 : la règle, qui remplace le contrôle du schéma, doit le refuser seule.
			[str_repeat('A', 256), FALSE],
		] as [$input, $accepted]) {

			$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

			$fw = new \FailWatch();

			$eCommunity->build(['quotationRegion'], ['quotationRegion' => $input]);

			if($accepted) {
				$this->assertTrue($fw->ok(), '« '.$input.' » est accepté');
				$this->assertEquals(($input === '') ? NULL : $input, $eCommunity['quotationRegion'], '« '.$input.' » est posé');
			} else {
				$this->assertEquals(['Community::quotationRegion.check'], array_column($fw->format(), 0), '« '.mb_substr($input, 0, 10).' » est refusé comme région non lue');
			}

		}

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$eCommunity['quotationRegion'] = NULL;

		foreach([PdfLib::REGION, 'autre'] as $scope) {

			$refused = FALSE;

			try {
				PdfLib::getCommunityQuotations($this->eStructureNetwork, $eCommunity, $this->getDate(), $scope);
			} catch(\NotExpectedAction) {
				$refused = TRUE;
			}

			$this->assertTrue($refused, 'la portée « '.$scope.' » est refusée à un groupe sans région');

		}

		$eCommunity['fqn'] = 'zztest-diffusion';
		$eCommunity['quotationRegion'] = 'RHA';

		$this->assertEquals('releves-de-prix-2026-09-10-zztest-diffusion.pdf', PdfLib::getCommunityFilename($eCommunity, '2026-09-10', PdfLib::COMMUNITY), 'le document du groupe porte son adresse');
		$this->assertEquals('releves-de-prix-2026-09-10-zztest-diffusion-rha.pdf', PdfLib::getCommunityFilename($eCommunity, '2026-09-10', PdfLib::REGION), 'celui de la région, la région en plus');
		$this->assertEquals('releves-de-prix-2026-09-10.pdf', PdfLib::getFilename('2026-09-10'), 'le relevé national garde son nom');

	}

	/**
	 * 8 bis. Le document de la région retire toutes les cotations masquées par le groupe, y compris
	 * deux voisines : un retrait pendant le parcours d'une collection saute l'élément suivant.
	 */
	public function testRegionExclusions(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$date = ReferenceLib::getLastDate();
		$month = (int)date('n', strtotime($date));

		// Trois cotations de saison au mois de l'arrêté, que le relevé de la région liste même sans prix.
		$this->getQuotationsBaseActive(3, fn(Quotation $eQuotation) => in_array($month, (array)$eQuotation['seasonMonths'], TRUE));

		$ids = array_keys(ResultLib::getByDate($date, ['area' => 'RHA', 'organic' => Reference::ALL])->getArrayCopy());

		// Voisines dans l'ordre du document, que `SuggestionLib::sortByPlant()` donne et qui n'est pas celui des
		// identifiants : les masques se lisent triés
		$excluded = $this->sorted([$ids[0], $ids[1]]);

		\user\ConnectionLib::setOnline($this->eUserAdmin);

		foreach($excluded as $id) {
			CommunityLib::updateExclusion($this->eStructureNetwork, ['quotation' => $id], FALSE);
		}

		\user\ConnectionLib::setOnline($this->eUserInitial);

		$this->assertEquals($excluded, $this->sorted(array_keys(CommunityLib::getExclusions($this->eStructureNetwork))), 'les deux cotations voisines sont masquées');

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$eCommunity['quotationRegion'] = 'RHA';

		$kept = array_keys(PdfLib::getCommunityQuotations($this->eStructureNetwork, $eCommunity, $date, PdfLib::REGION)->getArrayCopy());

		$this->assertEquals([], array_values(array_intersect($excluded, $kept)), 'aucune des deux n\'est dans le document');
		$this->assertEquals(array_slice($ids, 2), $kept, 'et toutes les autres y restent, dans leur ordre');

	}

	/**
	 * 9. Les circuits proposés au téléchargement d'une collecte : seulement ceux qui publient un
	 * prix, un document vide ne pouvant pas se signaler depuis un téléchargement (`Ajax.Query`
	 * enregistre la réponse d'erreur comme un fichier).
	 */
	public function testCircuits(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$eCollect = $this->seedClosedCollect();

		$this->assertEquals([], PdfLib::getCollectCircuits(CollectPriceLib::getByCollect($eCollect)), 'rien de gelé, rien à proposer');
		$this->assertEquals('', PdfUi::getCommunityLink($this->eStructureNetwork, $eCommunity, [], $eCollect), 'et pas de bouton sans circuit');

		$this->freeze($eCollect);

		$circuits = PdfLib::getCollectCircuits(CollectPriceLib::getByCollect($eCollect));

		$this->assertEquals([PdfLib::COMMUNITY => [Reference::PRIVATE]], $circuits, 'la vente directe seule, et jamais la portée régionale');

		$h = PdfUi::getCommunityLink($this->eStructureNetwork, $eCommunity, $circuits, $eCollect);

		$this->assertEquals(1, substr_count($h, 'community:downloadCollect?id='.$this->eStructureNetwork['id'].'&collect='.$eCollect['id']), 'le menu d\'une collecte mène au panneau, et ce lien est son seul chemin vers le PDF');
		$this->assertEquals(0, substr_count($h, '/export'), 'sans lien direct vers un circuit');

		$eCollectBoth = $this->seedClosedCollect('zzTest collecte deux circuits');

		$this->freeze($eCollectBoth, [Reference::PRIVATE, Reference::PRO]);

		$circuits = PdfLib::getCollectCircuits(CollectPriceLib::getByCollect($eCollectBoth));

		$this->assertEquals([PdfLib::COMMUNITY => [Reference::PRIVATE, Reference::PRO]], $circuits, 'les deux circuits gelés se proposent tous les deux');

	}

	/**
	 * Le chiffre « producteurs » du document du groupe : ceux dont l'arrêté a lu les prix, fermes et
	 * réponses sans compte, et non les fermes rattachées.
	 */
	public function testCommunityRespondents(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$date = $this->getDate();

		$this->assertEquals(0, PdfLib::getCommunityRespondents($this->eStructureNetwork, $date, NULL, Reference::ALL), 'deux fermes rattachées qui contribuent, mais aucun prix lu');

		[$eStructureFirst, $eStructureSecond] = array_values($this->producers);
		$eResponse = $this->seedResponse('repondant');

		foreach([
			['structure' => $eStructureFirst, 'type' => Reference::PRIVATE],
			['structure' => $eStructureFirst, 'type' => Reference::PRO],
			['structure' => $eStructureSecond, 'type' => Reference::PRIVATE, 'organic' => Reference::YES],
			['response' => $eResponse, 'type' => Reference::PRIVATE],
		] as $values) {
			$this->seedRespondent($date, $values);
		}

		$this->assertEquals(
			[3, 3, 1],
			[
				PdfLib::getCommunityRespondents($this->eStructureNetwork, $date, NULL, Reference::ALL),
				PdfLib::getCommunityRespondents($this->eStructureNetwork, $date, Reference::PRIVATE, Reference::ALL),
				PdfLib::getCommunityRespondents($this->eStructureNetwork, $date, Reference::PRO, Reference::ALL),
			],
			'une ferme présente sur les deux circuits compte une fois, la réponse sans compte compte aussi'
		);

		$this->assertEquals(
			[1, 0],
			[
				PdfLib::getCommunityRespondents($this->eStructureNetwork, $date, Reference::PRIVATE, Reference::YES),
				PdfLib::getCommunityRespondents($this->eStructureNetwork, $date, Reference::PRIVATE, Reference::NO),
			],
			'le mode de production ne compte que les lignes de ce mode'
		);

		$this->assertEquals(0, PdfLib::getCommunityRespondents($this->eStructureNetwork, new \DateTime($date)->modify('-1 day')->format('Y-m-d'), NULL, Reference::ALL), 'un autre arrêté ne les compte pas');

	}

	/**
	 * 11. Le document de la vente directe compte les producteurs de son circuit, à la date que
	 * porte son lien.
	 */
	public function testDocumentCountsRespondents(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$date = ReferenceLib::getLastDate();

		[$eStructureFirst, $eStructureSecond] = array_values($this->producers);

		// Quatre producteurs en vente directe et un cinquième en magasin, face aux trois fermes
		// rattachées du décor : ni les rattachements, ni les deux circuits ensemble ne donnent 4.
		$this->seedRespondent($date, ['structure' => $eStructureFirst, 'type' => Reference::PRIVATE]);
		$this->seedRespondent($date, ['structure' => $eStructureSecond, 'type' => Reference::PRIVATE]);
		$this->seedRespondent($date, ['response' => $this->seedResponse('ecran'), 'type' => Reference::PRIVATE]);
		$this->seedRespondent($date, ['response' => $this->seedResponse('ecran-bis'), 'type' => Reference::PRIVATE]);
		$this->seedRespondent($date, ['response' => $this->seedResponse('magasin'), 'type' => Reference::PRO]);

		$dataDocument = $this->callDocument([
			'id' => $this->eStructureNetwork['id'],
			'scope' => PdfLib::COMMUNITY,
			'date' => $date,
			'type' => Reference::PRIVATE,
		]);

		$this->assertEquals(\ViewAction::class, $dataDocument->action, 'le document de la vente directe se prépare');

		$this->assertEquals(4, $dataDocument->zones[0]['respondents'], 'le document compte les quatre producteurs de la vente directe');

	}

	public function testDocumentRefusesAnOpenCollect(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+7 days')), TRUE, 'zzTest collecte ouverte');

		$data = $this->callDocument([
			'id' => $this->eStructureNetwork['id'],
			'date' => $eCollect->getValuationDate(),
			'scope' => PdfLib::COMMUNITY,
			'collect' => $eCollect['id'],
			'both' => 1,
		]);

		$this->assertEquals(\NotExpectedAction::class, $data->action, 'le rendu que le navigateur sans tête vient chercher refuse une collecte ouverte');
		$this->assertFalse(isset($data->cQuotationPublished), 'sans rien avoir lu');

	}

	/**
	 * Le circuit lu dans un lien de téléchargement.
	 */
	public function testRequestedType(): void {

		$this->assertEquals(
			[NULL, NULL, Reference::PRO, Reference::PRIVATE, Reference::PRIVATE, Reference::PRIVATE],
			[
				PdfLib::getRequestedType(TRUE, NULL),
				PdfLib::getRequestedType(TRUE, Reference::PRO),
				PdfLib::getRequestedType(FALSE, Reference::PRO),
				PdfLib::getRequestedType(FALSE, Reference::PRIVATE),
				PdfLib::getRequestedType(FALSE, 'autre'),
				PdfLib::getRequestedType(FALSE, NULL),
			],
			'les deux, la vente en magasin, et la vente directe pour tout le reste'
		);

	}

	/**
	 * Une route `->read('nom')`, que `Route::getCompatiblePages()` de `callRoute()` ne connaît pas.
	 */
	private function callCollectRead(\user\User $eUser, array $get, string $page = 'downloadCollect'): \stdClass {

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		[$_GET, $_REQUEST] = [$get, $get];

		$data = new \stdClass();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'quotation/community:'.$page), $data);
			$data->action = 'aucune action';
		} catch(\Action $action) {
			$data->action = get_class($action);
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->eUserInitial);
			$this->forgetMemoization();
		}

		return $data;

	}

	/**
	 * Les prix gelés de plusieurs zones, sur une cotation de base : rend la cotation.
	 */
	private function freezeZones(Collect $eCollect, array $areas): Quotation {

		$eQuotation = $this->getQuotationBaseActive();

		$eQuotation['resultPrivate'] = ['n' => 5, 'price' => 3.0, 'median' => 3.0, 'min' => 2.0, 'max' => 4.0, 'lowest' => 1.0, 'highest' => 6.0];
		$eQuotation['resultPro'] = NULL;

		$grid = [];

		foreach($areas as $area) {
			$grid[$area] = [Reference::ALL => new \Collection([$eQuotation['id'] => $eQuotation])];
		}

		CollectPriceLib::freezeCollect($eCollect, $grid, FALSE);

		return $eQuotation;

	}

	public function testZones(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$network = (string)$this->eStructureNetwork['id'];
		$puyDeDome = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '63');
		$region = QuotationSetting::getCommunityRegionArea($this->eStructureNetwork['id'], QuotationSetting::getRegionByDepartment('63'));

		$cantal = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '15');
		$hauteLoire = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '43');

		$this->freezeZones($eCollect, [$network, $puyDeDome, $region, $cantal, $hauteLoire]);

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertEquals([$network, $region, $cantal, $hauteLoire, $puyDeDome], CollectPriceLib::getAreasByCollect($eCollect), 'le réseau, ses régions puis ses départements');

		$path = $this->getPath().'/export';
		$query = ['scope' => PdfLib::COMMUNITY, 'collect' => $eCollect['id'], 'type' => Reference::PRIVATE];

		foreach([
			'cinq zones' => $query + ['areas' => [$network, $puyDeDome, $region, $cantal, $hauteLoire]],
			'une zone d\'un autre réseau' => $query + ['areas' => ['1-63']],
			'« Les deux » à deux zones' => ['type' => PdfLib::BOTH] + $query + ['areas' => [$network, $puyDeDome]],
			'la fourchette à une zone' => $query + ['areas' => [$network], 'range' => 1],
			'la fourchette sans zone' => $query + ['range' => 1],
			'la fourchette sans collecte' => ['scope' => PdfLib::COMMUNITY, 'type' => Reference::PRIVATE, 'range' => 1],
			'des zones sans collecte' => ['scope' => PdfLib::COMMUNITY, 'type' => Reference::PRIVATE, 'areas' => [$network]],
			'des zones en portée régionale' => ['scope' => PdfLib::REGION] + $query + ['areas' => [$network]],
			'un élément tableau' => $query + ['areas' => [[$network]]],
		] as $case => $get) {

			$data = $this->callRoute($this->eUserAdmin, $path, $get);

			$this->assertEquals(\NotExpectedAction::class, $data->action, 'l\'export refuse '.$case);

			$dataDocument = $this->callDocument(['id' => $this->eStructureNetwork['id'], 'date' => $eCollect->getValuationDate()] + $get);

			$this->assertEquals(\NotExpectedAction::class, $dataDocument->action, 'et le rendu signé aussi');

		}

		$dataDocument = $this->callDocument(['id' => $this->eStructureNetwork['id'], 'date' => $eCollect->getValuationDate()] + $query + ['areas' => [$puyDeDome, $network]]);

		$this->assertEquals(\ViewAction::class, $dataDocument->action, 'deux zones se rendent');
		$this->assertEquals([$network, $puyDeDome], array_column($dataDocument->zones, 'area'), 'dans l\'ordre du panneau, quel que soit celui de l\'adresse');
		$this->assertEquals(1, $dataDocument->cQuotationPublished->count(), 'et leur cotation commune ne fait qu\'une ligne');
		$this->assertEquals([NULL, NULL], array_column($dataDocument->zones, 'respondents'), 'une zone sans effectif gelé n\'en imprime pas');

		$dataDocument = $this->callDocument(['id' => $this->eStructureNetwork['id'], 'date' => $eCollect->getValuationDate()] + $query + ['areas' => [$puyDeDome, $region, $network]]);

		$this->assertEquals(\ViewAction::class, $dataDocument->action, 'trois zones se rendent');
		$this->assertEquals([$network, $region, $puyDeDome], array_column($dataDocument->zones, 'area'), 'et suivent elles aussi l\'ordre du panneau');
		$this->assertFalse($dataDocument->range, 'sans la fourchette, qui ne se demande pas');

		$dataDocument = $this->callDocument(['id' => $this->eStructureNetwork['id'], 'date' => $eCollect->getValuationDate()] + $query + ['areas' => [$hauteLoire, $cantal, $region, $network], 'range' => 1]);

		$this->assertEquals(\ViewAction::class, $dataDocument->action, 'quatre zones se rendent');
		$this->assertEquals([$network, $region, $cantal, $hauteLoire], array_column($dataDocument->zones, 'area'), 'toujours dans l\'ordre du panneau');
		$this->assertTrue($dataDocument->range, 'avec la fourchette demandée');

		$result = $dataDocument->zones[0]['cQuotation']->first()['resultPrivate'];

		$this->assertEquals([2.0, 4.0], [$result['min'], $result['max']], 'la fourchette est la bornée, celle que le réseau publie');
		$this->assertFalse(isset($result['lowest']) or isset($result['highest']), 'et les extrêmes, réservés à l\'administrateur à l\'écran, n\'entrent pas dans un document qui se transmet');

		$data = $this->callCollectRead($this->eUserMember, ['id' => $this->eStructureNetwork['id'], 'collect' => $eCollect['id']]);

		$this->assertTrue($data->action !== \ViewAction::class, 'un membre n\'ouvre pas le panneau');

		$data = $this->callCollectRead($this->eUserAdmin, ['id' => $this->eStructureNetwork['id'], 'collect' => $eCollect['id']]);

		$this->assertEquals(\ViewAction::class, $data->action, 'un administrateur l\'ouvre');
		$this->assertEquals([$region], $data->panelZones['regions'], 'avec ses régions');
		$this->assertEquals([$cantal, $hauteLoire, $puyDeDome], array_column(array_filter($data->panelZones['departments'], fn(array $zone) => $zone['published']), 'area'), 'et ses départements publiés');

		$eCollectEmpty = $this->seedClosedCollect('zzTest collecte sans prix');

		$data = $this->callCollectRead($this->eUserAdmin, ['id' => $this->eStructureNetwork['id'], 'collect' => $eCollectEmpty['id']]);

		$this->assertEquals(\NotExpectedAction::class, $data->action, 'sans prix publié, le panneau ne s\'ouvre pas');

	}

	/**
	 * L'aperçu du panneau : les barrières de l'export, le contrôle de `areas[]`, et rien qui se lise
	 * dans l'adresse hors de ce que la collecte porte.
	 */
	public function testPreviewCollect(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$network = (string)$this->eStructureNetwork['id'];
		$puyDeDome = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '63');
		$cantal = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '15');
		$hauteLoire = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '43');
		$region = QuotationSetting::getCommunityRegionArea($this->eStructureNetwork['id'], QuotationSetting::getRegionByDepartment('63'));

		$eQuotation = $this->freezeZones($eCollect, [$network, $puyDeDome, $region, $cantal, $hauteLoire]);

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$query = ['id' => $this->eStructureNetwork['id'], 'collect' => $eCollect['id'], 'scope' => PdfLib::COMMUNITY, 'type' => Reference::PRIVATE];
		$preview = fn(\user\User $eUser, array $get) => $this->callCollectRead($eUser, $get, 'previewCollect');

		$this->callDocument(['id' => $this->eStructureNetwork['id'], 'date' => $eCollect->getValuationDate()] + $query + ['areas' => [$network]]);

		$this->assertTrue($preview(new \user\User(), $query + ['areas' => [$network]])->action !== \ViewAction::class, 'un anonyme ne voit pas l\'aperçu');
		$this->assertTrue($preview($this->eUserMember, $query + ['areas' => [$network]])->action !== \ViewAction::class, 'un membre non plus');

		$data = $preview($this->eUserAdmin, $query + ['areas' => [$puyDeDome, $region, $network, $cantal], 'range' => 1]);

		$this->assertEquals(\ViewAction::class, $data->action, 'un administrateur la voit, à quatre zones');
		$this->assertEquals([$network, $region, $cantal, $puyDeDome], array_column($data->zones, 'area'), 'dans l\'ordre du panneau');
		$this->assertTrue($data->range, 'avec la fourchette demandée');

		$dataDocument = $this->callDocument(['id' => $this->eStructureNetwork['id'], 'date' => $eCollect->getValuationDate()] + $query + ['areas' => [$network, $region, $cantal, $puyDeDome], 'range' => 1]);

		$this->assertEquals(
			[array_column($dataDocument->zones, 'area'), $dataDocument->cQuotationPublished->getIds(), $dataDocument->date, $dataDocument->range],
			[array_column($data->zones, 'area'), $data->cQuotationPublished->getIds(), $data->date, $data->range],
			'et elle montre ce que rend le document signé'
		);

		$dataForged = $preview($this->eUserAdmin, $query + ['areas' => [$network], 'date' => '2001-01-01', 'scope' => PdfLib::REGION, 'outside' => 1]);

		$this->assertEquals([\ViewAction::class, $eCollect->getValuationDate(), PdfLib::COMMUNITY], [$dataForged->action, $dataForged->date, $dataForged->scope], 'la date, la portée et la variante ne se lisent pas dans l\'adresse');

		foreach([
			'cinq zones' => $query + ['areas' => [$network, $puyDeDome, $region, $cantal, $hauteLoire]],
			'une zone d\'un autre réseau' => $query + ['areas' => ['1-63']],
			'« Les deux » à deux zones' => ['type' => PdfLib::BOTH] + $query + ['areas' => [$network, $puyDeDome]],
			'la fourchette à une zone' => $query + ['areas' => [$network], 'range' => 1],
			'un élément tableau' => $query + ['areas' => [[$network]]],
			'une collecte d\'un autre réseau' => ['collect' => 1] + $query + ['areas' => [$network]],
		] as $case => $get) {
			$this->assertEquals(\NotExpectedAction::class, $preview($this->eUserAdmin, $get)->action, 'l\'aperçu refuse '.$case);
		}

		$dataPro = $preview($this->eUserAdmin, ['type' => Reference::PRO] + $query + ['areas' => [$network]]);

		$this->assertEquals([\ViewAction::class, 0], [$dataPro->action, $dataPro->cQuotationPublished->count()], 'un choix sans prix se montre, sans erreur');

		$eCollectOpen = $this->seedCollect(new \DateTime(\Clock::date())->modify('+1 day')->format('Y-m-d'), TRUE, 'zzTest collecte ouverte');

		$this->assertTrue($preview($this->eUserAdmin, ['collect' => $eCollectOpen['id']] + $query)->action !== \ViewAction::class, 'une collecte ouverte n\'a pas d\'aperçu');

		$eQuotationHostile = $data->cQuotationPublished[$eQuotation['id']];
		$eQuotationHostile['name'] = '<img src=x onerror=alert(1)>';

		$cSectorHostile = $data->cSector->find(fn($eSector) => TRUE);

		foreach($cSectorHostile as $eSector) {
			$eSector['name'] = '<b>filiere</b>';
		}

		foreach($data->zones as $zone) {
			$zone['cQuotation'][$eQuotation['id']]['name'] = $eQuotationHostile['name'];
		}

		$data->eCollect['word'] = '<script>mot</script>';
		$data->eCollect['wordBy'] = new \user\User(['id' => 1, 'firstName' => '<i>prenom', 'lastName' => 'nom', 'visibility' => \user\User::PUBLIC]);

		$html = new PdfUi()->getCommunity($data->eStructure, $data->eCommunity, $data->eCollect, $data->cQuotationPublished, $cSectorHostile, $data->scope, $data->type, $data->date, $data->zones, $data->range);

		$this->assertFalse(str_contains($html, '<img src=x'), 'le nom d\'une cotation sort encodé');
		$this->assertFalse(str_contains($html, '<b>filiere'), 'celui d\'une filière aussi');
		$this->assertFalse(str_contains($html, '<script>mot') or str_contains($html, '<i>prenom'), 'le mot du réseau et son signataire de même');
		$this->assertFalse(str_contains($html, \util\TextUi::money(1.0, precision: 2)) or str_contains($html, \util\TextUi::money(6.0, precision: 2)), 'et les extrêmes ne sortent dans aucun rendu');

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructureNetwork);
		$eFeature['hasQuotation'] = FALSE;
		\structure\FeatureLib::update($eFeature, ['hasQuotation']);

		$this->forgetMemoization();

		$this->assertTrue($preview($this->eUserAdmin, $query + ['areas' => [$network]])->action !== \ViewAction::class, 'un réseau éteint n\'a pas d\'aperçu');

	}

	/**
	 * 12. La fourchette dans les relevés : sous chaque prix du relevé « Les deux » d'un groupe, celui
	 * que l'envoi joint aux fermes, jamais dans le relevé national « Les deux », et nulle part
	 * quand ses bornes sont égales au centime.
	 *
	 * Deux cotations gelées sur le réseau et le Puy-de-Dôme : la première a des bornes distinctes
	 * sur les deux circuits, la seconde des bornes égales. Chaque relevé se rend comme la vue le
	 * rend, sur ce que prépare la page signée.
	 */
	public function testPriceRange(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->assertEquals(
			[FALSE, FALSE, FALSE, TRUE],
			[
				CollectUi::hasPriceRange(['min' => NULL, 'max' => 3.0]),
				CollectUi::hasPriceRange(['min' => 2.5, 'max' => 2.5]),
				CollectUi::hasPriceRange(['min' => 2.001, 'max' => 2.004]),
				CollectUi::hasPriceRange(['min' => 2.0, 'max' => 2.01]),
			],
			'une fourchette demande deux bornes qui diffèrent au centime'
		);

		$cQuotation = $this->getQuotationsBaseActive(2);

		$eQuotationRange = $cQuotation->first();
		$eQuotationEqual = $cQuotation->last();

		$result = fn(float $price, float $min, float $max) => ['n' => 5, 'price' => $price, 'median' => $price, 'min' => $min, 'max' => $max, 'lowest' => $min, 'highest' => $max];

		$cQuotationFrozen = new \Collection([
			$eQuotationRange['id'] => new Quotation(['id' => $eQuotationRange['id'], 'resultPrivate' => $result(3.0, 2.0, 4.0), 'resultPro' => $result(5.5, 5.0, 7.0)]),
			$eQuotationEqual['id'] => new Quotation(['id' => $eQuotationEqual['id'], 'resultPrivate' => $result(2.5, 2.5, 2.5), 'resultPro' => $result(1.5, 1.5, 1.5)]),
		]);

		$eCollect = $this->seedClosedCollect();

		$network = (string)$this->eStructureNetwork['id'];
		$puyDeDome = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '63');

		CollectPriceLib::freezeCollect($eCollect, [
			$network => [Reference::ALL => $cQuotationFrozen],
			$puyDeDome => [Reference::ALL => $cQuotationFrozen],
		], FALSE);

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$range = fn(float $min, float $max) => \util\TextUi::money($min, precision: 2).' – '.\util\TextUi::money($max, precision: 2);

		$rangePrivate = $range(2.0, 4.0);
		$rangePro = $range(5.0, 7.0);
		$rangeEqual = $range(2.5, 2.5);
		$rangeEqualPro = $range(1.5, 1.5);

		$render = function(array $get): string {

			$data = $this->callDocument(['id' => $this->eStructureNetwork['id']] + $get);

			$this->assertEquals(\ViewAction::class, $data->action, 'le relevé se prépare ('.http_build_query($get).')');

			return new PdfUi()->getCommunity($data->eStructure, $data->eCommunity, $data->eCollect, $data->cQuotationPublished, $data->cSector, $data->scope, $data->type, $data->date, $data->zones, $data->range);

		};

		$query = ['scope' => PdfLib::COMMUNITY, 'collect' => $eCollect['id'], 'date' => $eCollect->getValuationDate()];

		$dataBoth = $this->callDocument(['id' => $this->eStructureNetwork['id']] + $query + ['both' => 1]);

		if($this->assertDecorPresent($dataBoth->action === \ViewAction::class and $dataBoth->cQuotationPublished->count() === 2, 'les deux cotations gelées dans le relevé « Les deux » de la collecte') === FALSE) {
			return;
		}

		$cSectorPrinted = $dataBoth->cSector->find(fn(Sector $eSector) => $dataBoth->cQuotationPublished->find(fn(Quotation $eQuotation) => $eQuotation['sector']->is($eSector))->notEmpty());

		if($this->assertDecorPresent($cSectorPrinted->notEmpty(), 'une filière du réseau qui porte les deux cotations') === FALSE) {
			return;
		}

		$html = $render($query + ['both' => 1]);

		$this->assertTrue(str_contains($html, $rangePrivate) and str_contains($html, $rangePro), 'le relevé « Les deux » d\'une collecte porte la fourchette des deux circuits');
		$this->assertFalse(str_contains($html, $rangeEqual) or str_contains($html, $rangeEqualPro), 'mais pas celle d\'un prix aux bornes égales');

		$html = new PdfUi()->get($dataBoth->cQuotationPublished, $dataBoth->cSector, ['type' => Reference::PRIVATE, 'area' => QuotationSetting::COUNTRY_SPLIT, 'organic' => Reference::ALL], $dataBoth->date, 0, TRUE);

		$this->assertTrue(str_contains($html, \util\TextUi::money(5.5, precision: 2)), 'le relevé national « Les deux » imprime les mêmes prix');
		$this->assertFalse(str_contains($html, $rangePrivate) or str_contains($html, $rangePro), 'sans aucune fourchette');

		$html = $render($query + ['type' => Reference::PRIVATE]);

		$this->assertTrue(str_contains($html, $rangePrivate), 'le relevé d\'une zone garde sa colonne Fourchette');
		$this->assertFalse(str_contains($html, $rangeEqual), 'vide aux bornes égales');

		$html = $render($query + ['type' => Reference::PRIVATE, 'areas' => [$network, $puyDeDome], 'range' => 1]);

		$this->assertEquals(2, substr_count($html, $rangePrivate), 'les zones en regard portent la fourchette sous le prix de chaque zone');
		$this->assertFalse(str_contains($html, $rangeEqual), 'et rien sous un prix aux bornes égales');

	}

	/**
	 * 10. Les routes du lot selon le droit.
	 */
	public function testRoutes(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosedCollect();

		$data = $this->callRoute($this->eUserMember, $this->getPath());

		$this->assertEquals([\CommunityAction::class, FALSE], [$data->action, $data->manage], 'un membre entre sans gestion');
		$this->assertFalse(property_exists($data, 'eCollect'), 'et sans collecte, dont l\'état d\'envoi et le téléchargement sont des propriétés');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id']);

		$this->assertEquals([\CommunityAction::class, TRUE], [$data->action, $data->manage], 'un administrateur ouvre la page de la collecte');
		$this->assertEquals(['remaining', 'sent', 'sentAt'], array_keys($data->eCollect['report']), 'qui prépare l\'état d\'envoi sur la collecte');
		$this->assertEquals([], $data->eCollect['circuits'], 'et ne propose aucun téléchargement tant que rien n\'est gelé');

		$data = $this->callRoute($this->eUserMember, $this->getPath().'/collecte/'.$eCollect['id']);

		$this->assertEquals([\CommunityAction::class, FALSE], [$data->action, $data->manage], 'un membre ouvre la page d\'une collecte demandée, sans gestion');
		$this->assertFalse(isset($data->eCollect['report']), 'et sans l\'état d\'envoi, qui appartient à l\'administrateur');

		$data = $this->callRoute($this->eUserMember, $this->getPath().'/export', ['scope' => PdfLib::COMMUNITY]);

		$this->assertTrue(in_array($data->action, ['aucune action', \PdfAction::class], TRUE) === FALSE, 'le téléchargement est refusé à un membre ('.$data->action.')');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/export', ['scope' => PdfLib::REGION]);

		$this->assertEquals(\NotExpectedAction::class, $data->action, 'le document de la région est refusé à un réseau sans région');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/export', ['scope' => PdfLib::COMMUNITY, 'collect' => 0]);

		$this->assertEquals(\NotExpectedAction::class, $data->action, 'une collecte qui n\'est pas celle du réseau est refusée');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/export', ['scope' => PdfLib::COMMUNITY, 'collect' => $eCollect['id'], 'type' => Reference::PRO]);

		$this->assertEquals(\FailAction::class, $data->action, 'un lien forgé vers un circuit sans prix répond par un refus lisible');

	}

}
?>
