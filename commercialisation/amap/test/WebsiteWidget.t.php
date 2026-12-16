<?php
namespace amap;

/**
 * Les widgets d'AMAP posés sur une page de site : `@producers`, `@distributions` et `@membership`.
 *
 * Ce qui s'y prouve :
 * 1. la sélection du site charge `type` sur sa structure, sans quoi `isAmap()` répond faux partout et
 *    les deux widgets se blanchissent sur toutes les AMAP à la fois, sans erreur ;
 * 2. la liste ne publie que les producteurs actifs, et un producteur retiré disparaît de la page
 *    publiée sans qu'on y retouche (critère 2 du besoin) ;
 * 3. le calendrier publie les distributions à venir, annulées comprises et marquées ;
 * 4. un jeton posé sur un site qui n'est pas celui d'une AMAP ne rend rien, plutôt que son texte ;
 * 5. une page sans jeton rend exactement ce qu'elle rendait (critère 3, non-régression) ;
 * 6. le bouton d'adhésion ne se rend que si le formulaire en ligne est ouvert, mène à l'adresse
 *    absolue du formulaire de cette AMAP, et le panneau de gestion envoie aux réglages quand il est
 *    fermé ; ce qu'engage l'adhésion se lit sur les réglages d'aujourd'hui, les permanences se
 *    taisant quand aucun poste n'est déclaré ; sur une AMAP fermée, le bloc reste, sans bouton ;
 * 7. les producteurs sont rangés par nom, et la photo déposée par le bureau comme la mention bio ne
 *    paraissent que pour le producteur qui les porte.
 *
 * Le décor vient de `amap\DistributionFixtureTest` : il sème les structures et sait poser une saison
 * par le chemin du produit.
 */
class WebsiteWidgetTest extends DistributionFixtureTest {

	public function testStructureCarriesType(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->website($eStructureAmap);

		$eWebsite = \website\WebsiteLib::getByStructure($eStructureAmap);

		$this->assertTrue($eWebsite['structure']->isAmap(), 'la sélection du site porte le type de sa structure');
		$this->assertFalse($this->render(WidgetLib::getProducers($eWebsite)) === '', 'donc le widget ne se blanchit pas sur une AMAP');

	}

	public function testProducersOnlyActive(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->join($eStructureAmap, $this->getStructure($this->structureFirst));
		$eProducerSecond = $this->join($eStructureAmap, $this->getStructure($this->structureSecond));

		ProducerLib::archive($eProducerSecond);

		$producers = $this->getUsed(WidgetLib::getProducers($eWebsite))['cProducer']->getColumnCollection('producer')->getIds();

		$this->assertTrue(in_array($this->getStructure($this->structureFirst)['id'], $producers), 'le producteur actif est publié');
		$this->assertFalse(in_array($eProducerSecond['producer']['id'], $producers), 'celui qui ne livre plus quitte la page sans qu\'on la retouche');

	}

	/**
	 * Les producteurs dans l'ordre de leurs noms. Le premier est certifié bio, et le bureau a déposé sa
	 * photo ; le second, cas creux du parc, n'a ni photo ni mention bio.
	 */
	public function testProducersCards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eStructureFirst['organic'] = \structure\Structure::YES;
		\structure\StructureLib::update($eStructureFirst, ['organic']);

		$eProducerFirst = $this->join($eStructureAmap, $eStructureFirst);
		$this->join($eStructureAmap, $this->getStructure($this->structureSecond));

		// Une empreinte à la forme de la colonne, sans fichier derrière : le widget ne fait qu'en tirer
		// une adresse, dont le vingtième caractère dit le format (`j` pour JPEG). Le dépôt réel est
		// éprouvé par `commercialisation/amap/test/ProducerPhoto.t.php`.
		$eProducerFirst['photo'] = 'zztestzztestzztest0j#000000001';
		ProducerLib::update($eProducerFirst, ['photo']);

		$widget = WidgetLib::getProducers($eWebsite);

		$this->assertEquals([self::NAME_STRUCTURE_FIRST, self::NAME_STRUCTURE_SECOND], array_values($this->getUsed($widget)['cProducer']->getColumnCollection('producer')->getColumn('name')), 'une fiche par producteur, dans l\'ordre des noms');

		$html = $this->render($widget);

		$this->assertEquals(1, substr_count($html, 'zztestzztestzztest0j'), 'une seule photo, celle du producteur qui en a une, à l\'adresse tirée de son empreinte');
		$this->assertEquals(1, substr_count($html, 'organic.png'), 'une seule mention bio, celle de la structure certifiée');

	}

	public function testProducersEmpty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eWebsite = $this->website($this->getStructure($this->amap));

		$widget = WidgetLib::getProducers($eWebsite);

		$this->assertTrue($this->getUsed($widget)['cProducer']->empty(), 'témoin : une AMAP sans producteur');
		$this->assertTrue($this->render($widget) !== '', 'rend une phrase et non un trou');

	}

	public function testDistributionsShowsCanceled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// La saison passe par le chemin du produit, qui écrit `createdBy` sur le catalogue de la
		// boutique : sans personne en ligne, la base refuse l'écriture du décor.
		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 3);

		$eDistributionCanceled = $cDistribution->last();

		$htmlBefore = $this->render(WidgetLib::getDistributions($eWebsite));

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled]), Distribution::CANCELED);

		$widget = WidgetLib::getDistributions($eWebsite);
		$cDistributionPublished = $this->getUsed($widget)['cDistribution'];

		$this->assertEquals($cDistribution->count(), $cDistributionPublished->count(), 'le calendrier porte toutes les dates à venir');
		$this->assertEquals(Distribution::CANCELED, $cDistributionPublished[$eDistributionCanceled['id']]['status'], 'la date annulée comprise');
		$this->assertDiffer($htmlBefore, $this->render($widget), 'et elle y est marquée');

	}

	/**
	 * Une date annulée ne titre jamais l'en-tête, même quand elle est la plus proche : la prochaine
	 * distribution est la première qui aura lieu (décision du 22/09 22:25, point 2). L'aperçu borné à
	 * une date choisit la même, le choix étant fait sur tout le calendrier avant la borne.
	 */
	public function testDistributionsNextSkipsCanceled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->configure($eStructureAmap);
		$this->season($eStructureAmap, 3);

		$cDistribution = DistributionLib::getUpcomingByAmap($eStructureAmap, ['id'], onlyActive: FALSE);
		$distributions = array_values($cDistribution->getIds());

		$this->assertTrue(count($distributions) >= 2, 'le décor ne porte pas deux dates, le contrôle ne prouverait rien');

		$next = fn(int $limit = 0) => $this->getUsed(WidgetLib::getDistributions($eWebsite, $limit))['eDistributionNext']['id'];

		$this->assertEquals($distributions[0], $next(), 'sans annulation, l\'en-tête titre la date la plus proche, sans quoi le contrôle suivant ne prouve rien');

		DistributionLib::updateStatusCollection(new \Collection([$cDistribution->first()]), Distribution::CANCELED);

		$this->assertEquals($distributions[1], $next(), 'l\'en-tête titre la première date maintenue, pas la date annulée');
		$this->assertEquals($distributions[1], $next(1), 'l\'aperçu borné à une date met en avant la même date que le site');

	}

	/**
	 * Une ligne ne réimprime pas une heure déjà lue ailleurs, et cette heure a deux sources que la
	 * fixture ne montre jamais ensemble. Les deux décors sont donc éprouvés l'un après l'autre :
	 * d'abord le créneau porté par le lieu et par lui seul, qui est le cas mesuré en dev ; puis la
	 * date mise en avant portant le sien pendant que les autres retombent sur celui du lieu, où
	 * comparer au seul en-tête laisserait les 46 lignes réimprimer le créneau du lieu.
	 *
	 * La fixture ne pose de créneau nulle part, donc elle n'éprouve aucun des deux telle quelle.
	 */
	public function testDistributionsSlotNotRepeated(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 3);

		$ePoint = \shop\PointLib::getByStructure($eStructureAmap)[\shop\Point::PLACE]->first();

		$ePoint['slotStart'] = '18:00:00';
		$ePoint['slotEnd'] = '19:30:00';

		\shop\PointLib::update($ePoint, ['slotStart', 'slotEnd']);

		$html = $this->render(WidgetLib::getDistributions($eWebsite));

		$this->assertEquals(1, substr_count($html, '18:00'), 'l\'en-tête porte le créneau du lieu, qui ne sort qu\'une fois, malgré '.$cDistribution->count().' dates');

		// Second décor : la date mise en avant porte son propre créneau, les autres non. Elles
		// retombent sur celui du lieu, qui diffère alors de l'en-tête.
		$eDistributionNext = DistributionLib::getUpcomingByAmap($eStructureAmap, ['id', 'slotStart', 'slotEnd'], onlyActive: FALSE)->first();

		$eDistributionNext['slotStart'] = '17:00:00';
		$eDistributionNext['slotEnd'] = '18:30:00';

		DistributionLib::update($eDistributionNext, ['slotStart', 'slotEnd']);

		$html = $this->render(WidgetLib::getDistributions($eWebsite));

		$this->assertEquals(1, substr_count($html, '17:00'), 'le créneau propre de la date mise en avant sort, une fois');
		$this->assertEquals(0, substr_count($html, '18:00'), 'et celui du lieu ne ressort sur aucune ligne');

	}

	/**
	 * Une saison dont toutes les dates à venir sont annulées : l'en-tête ne met pas en avant une date
	 * qui n'aura pas lieu, il le dit, et le calendrier garde les deux.
	 */
	public function testDistributionsAllCanceled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 3);

		$this->cancelAll($cDistribution);

		$widget = WidgetLib::getDistributions($eWebsite);
		$used = $this->getUsed($widget);

		$this->assertTrue($used['eDistributionNext']->empty(), 'l\'en-tête ne met aucune date en avant');
		$this->assertEquals($cDistribution->count(), $used['cDistribution']->count(), 'le calendrier garde toutes les dates annulées');
		$this->assertDiffer(new WidgetUi()->getDistributions(new \Collection(), new Distribution()), $this->render($widget), 'et l\'en-tête ne se dit pas comme hors saison');

	}

	/**
	 * Une distribution sans point de retrait : l'en-tête ne rend pas le second cadre, plutôt que d'y
	 * répondre ce qui reste à faire au bureau sur une page que lisent ses visiteurs. Le décor est bâti
	 * en mémoire, aucune distribution de dev n'étant dans ce cas.
	 */
	public function testDistributionsWithoutPoint(): void {

		$eDistribution = new Distribution([
			'status' => Distribution::ACTIVE,
			'slotStart' => NULL,
			'slotEnd' => NULL,
			'cPoint' => new \Collection(),
			'shopDate' => new \shop\Date(['deliveryDate' => '2026-10-08']),
			'withYear' => FALSE
		]);

		$html = new WidgetUi()->getDistributions(new \Collection([$eDistribution]), $eDistribution);

		$this->assertFalse(str_contains($html, 'Aucun point de retrait'), 'la phrase du back-office ne part pas sur la page publique');

		$eDistribution['cPoint'] = new \Collection([1 => new \shop\Point([
			'id' => 1,
			'name' => 'Halle',
			'address' => NULL,
			'place' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		])]);

		$html = new WidgetUi()->getDistributions(new \Collection([$eDistribution]), $eDistribution);

		$this->assertTrue(str_contains($html, 'Halle'), 'le point revient dès qu\'il y en a un, sans quoi le contrôle ne prouverait rien');

	}

	public function testDistributionsEmpty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eWebsite = $this->website($this->getStructure($this->amap));

		$widget = WidgetLib::getDistributions($eWebsite);

		$this->assertTrue($this->getUsed($widget)['eDistributionNext']->empty(), 'hors saison, aucun en-tête sans date');
		$this->assertTrue($this->render($widget) !== '', 'et le jeton rend une phrase');

	}

	public function testTokensReadOnceForThePage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eWebsite = $this->website($this->getStructure($this->amap));

		$codes = '';

		for($i = 1; $i < 10; $i++) {
			$codes .= ' @producers='.$i.' @distributions='.$i;
		}

		$eWebpageOne = $this->webpage($eWebsite, 'zztest-une-fois', '<p>@producers @distributions</p>');
		$eWebpageMany = $this->webpage($eWebsite, 'zztest-dix-fois', '<p>@producers @distributions'.$codes.'</p>');

		$queriesOne = $this->countQueries(fn() => \website\WidgetLib::fill($eWebsite, $eWebpageOne));
		$queriesMany = $this->countQueries(fn() => \website\WidgetLib::fill($eWebsite, $eWebpageMany));

		$this->assertEquals(20, count($eWebpageMany['widgets']), 'chaque code écrit a son widget');
		$this->assertEquals($queriesOne, $queriesMany, 'dix codes de chaque widget coûtent les lectures d\'un seul');

	}

	public function testTokenOnOtherStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureProducer = $this->getStructure($this->producer);
		$eWebsite = $this->website($eStructureProducer);

		$eWebpage = $this->webpage($eWebsite, 'zztest-producteurs', '<p>@producers</p><p>@distributions</p>');

		\website\WidgetLib::fill($eWebsite, $eWebpage);

		$this->assertEquals(['@producers', '@distributions'], array_keys($eWebpage['widgets']), 'les deux jetons sont reconnus partout');
		$this->assertEquals('', $this->render($eWebpage['widgets']['@producers']), 'un site qui n\'est pas celui d\'une AMAP ne publie rien');
		$this->assertEquals('', $this->render($eWebpage['widgets']['@distributions']), 'et le texte du jeton ne s\'affiche pas non plus');

	}

	public function testWebpageWithoutToken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$content = '<main><p>Notre AMAP distribue chaque jeudi.</p></main>';
		$eWebpage = $this->webpage($eWebsite, 'zztest-sans-jeton', $content);

		\website\WidgetLib::fill($eWebsite, $eWebpage);

		$this->assertEquals([], $eWebpage['widgets'], 'une page sans jeton ne charge rien');
		$this->assertEquals(
			new \editor\EditorUi()->value($content, attributes: ['id' => 'reador-widget']),
			new \editor\EditorUi()->value($content, ['widgets' => $eWebpage['widgets']], ['id' => 'reador-widget']),
			'et son contenu ressort intact'
		);

	}

	public function testMembershipFormOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->form($eStructureAmap, TRUE);

		$html = $this->render(WidgetLib::getMembership($eWebsite));
		$url = \Lime::getUrl().'/amap/'.$eStructureAmap['id'].'/adherer';

		$this->assertTrue(WidgetLib::hasMembership($eWebsite), 'le formulaire ouvert allume le widget');
		$this->assertTrue(str_contains($html, 'href="'.$url.'"'), 'le bouton mène au formulaire de cette AMAP, par son adresse absolue : '.$html);
		$this->assertTrue(str_starts_with($url, 'http'), 'une adresse qui ne dépend pas du domaine du site');

	}

	/**
	 * G11-01 : une AMAP fermée ne prend plus de demande d'adhésion. Le formulaire resté ouvert dans ses
	 * réglages ne rend plus le bouton, et le bloc reste pour dire pourquoi.
	 */
	public function testMembershipCollectiveClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->form($eStructureAmap, TRUE);

		// En direct, comme `amap\SubscriptionAmapClosedTest` : `StructureLib::close()` est le geste d'un
		// écran, et `build()` n'aurait rien à vérifier sur un statut que le test veut exactement.
		\structure\Structure::model()->update($eStructureAmap, ['status' => \structure\Structure::CLOSED]);

		$html = $this->render(WidgetLib::getMembership($this->website($eStructureAmap)));

		$this->assertFalse(str_contains($html, '/adherer'), 'le bouton mène encore au formulaire d\'une AMAP fermée : '.$html);
		$this->assertTrue($html !== '', 'le bloc disparaît au lieu de dire que l\'AMAP est fermée');

	}

	public function testMembershipSaysWhatItCommits(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock('2026-10-08 10:00:00');

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->settings($eStructureAmap, ['form'], NULL, Configuration::ANNIVERSARY, NULL);

		$this->assertEquals(['endAt' => NULL, 'hasDuties' => FALSE], $this->getMembership($eWebsite), 'ni cotisation ni permanences');
		$htmlBureau = $this->render(WidgetLib::getMembership($eWebsite));

		$this->settings($eStructureAmap, ['form', 'duties'], NULL, Configuration::ANNIVERSARY, NULL);

		$this->assertFalse($this->getMembership($eWebsite)['hasDuties'], 'les permanences allumées sans aucun poste ne font tenir de permanence à personne');
		$this->assertEquals($htmlBureau, $this->render(WidgetLib::getMembership($eWebsite)), 'la phrase se tait');

		$this->settings($eStructureAmap, ['form', 'membership', 'duties'], 15.0, Configuration::ANNIVERSARY, NULL, [['name' => 'Accueil', 'places' => 2]]);

		$this->assertEquals(['endAt' => '2027-10-07', 'hasDuties' => TRUE], $this->getMembership($eWebsite), 'l\'adhésion vaut un an, et chaque adhérent tient des permanences');
		$this->assertTrue(str_contains($this->render(WidgetLib::getMembership($eWebsite)), \util\TextUi::money(15.0)), 'pour la cotisation réglée');

		$this->settings($eStructureAmap, ['form', 'membership'], NULL, Configuration::FIXED_DATE, '2026-09-30');

		$this->assertEquals(['endAt' => '2027-09-30', 'hasDuties' => FALSE], $this->getMembership($eWebsite), 'une date fixe donne la prochaine échéance, les permanences éteintes se taisent');

		$this->settings($eStructureAmap, ['form', 'membership'], 20.0, Configuration::FIXED_DATE, '2026-12-31');

		$this->assertEquals('2026-12-31', $this->getMembership($eWebsite)['endAt'], 'l\'échéance de l\'année quand elle est encore à venir');
		$this->assertTrue(str_contains($this->render(WidgetLib::getMembership($eWebsite)), \util\TextUi::money(20.0)), 'pour la cotisation réglée');

	}

	public function testMembershipFormClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->form($eStructureAmap, FALSE);

		$this->assertFalse(WidgetLib::hasMembership($eWebsite), 'le formulaire fermé éteint le widget');
		$this->assertEquals('', $this->render(WidgetLib::getMembership($eWebsite)), 'qui ne rend rien, ni bouton ni texte du jeton');

	}

	public function testMembershipToken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->form($eStructureAmap, TRUE);

		$eWebpage = $this->webpage($eWebsite, 'zztest-adherer', '<main><p>@membership</p></main>');

		\website\WidgetLib::fill($eWebsite, $eWebpage);

		$this->assertEquals(['@membership'], array_keys($eWebpage['widgets']), 'le jeton est reconnu');
		$this->assertTrue(str_contains(new \editor\EditorUi()->value($eWebpage['content'], ['widgets' => $eWebpage['widgets']]), '/amap/'.$eStructureAmap['id'].'/adherer'), 'et remplacé par le bouton sur la page publiée');

		$eStructureProducer = $this->getStructure($this->producer);
		$eWebsiteProducer = $this->website($eStructureProducer);

		$this->assertEquals('', $this->render(WidgetLib::getMembership($eWebsiteProducer)), 'un site qui n\'est pas celui d\'une AMAP ne publie rien');

	}

	public function testMembershipPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eWebsite = $this->website($eStructureAmap);

		$this->form($eStructureAmap, FALSE);

		$closed = new WidgetUi()->getMembershipPanel($eWebsite['structure'], WidgetLib::hasMembership($eWebsite), WidgetLib::getMembership($eWebsite))->body;

		$this->assertTrue(str_contains($closed, 'href="'.ConfigurationUi::urlFeatures($eStructureAmap).'"'), 'fermé, le panneau mène aux réglages qui ouvrent le formulaire');
		$this->assertFalse(str_contains($closed, '@membership'), 'et ne propose pas un code qui ne rendrait rien');

		$this->form($eStructureAmap, TRUE);

		$open = new WidgetUi()->getMembershipPanel($eWebsite['structure'], WidgetLib::hasMembership($eWebsite), WidgetLib::getMembership($eWebsite))->body;

		$this->assertTrue(str_contains($open, '@membership'), 'ouvert, il donne le code');

	}

	/**
	 * Le formulaire ouvert ou fermé par l'interrupteur des fonctionnalités, que `amap\FeatureTest`
	 * éprouve, puis la purge de `ConfigurationLib::getByStructure()`, qui mémoïse la ligne pour tout le
	 * processus.
	 */
	private function form(\structure\Structure $eStructure, bool $open): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$fw = new \FailWatch();

		$eConfiguration->build(['features'], ['feature' => 'form', 'value' => $open ? '1' : '0']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('interrupteur refusé : '.json_encode($fw->get())));

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

	}

	/**
	 * Les réglages que le bloc d'adhésion lit, écrits sans `build()` : il vérifierait chaque colonne
	 * contre son formulaire de réglages, et le cas éprouvé n'est que leur combinaison, que chaque
	 * formulaire accepte séparément.
	 */
	private function settings(\structure\Structure $eStructure, array $features, ?float $amount, string $renewAt, ?string $renewDate, array $duties = []): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$eConfiguration['features'] = $features;
		$eConfiguration['membershipRenewAt'] = $renewAt;
		$eConfiguration['membershipRenewDate'] = $renewDate;
		$eConfiguration['duties'] = $duties;

		ConfigurationLib::update($eConfiguration, ['features', 'membershipRenewAt', 'membershipRenewDate', 'duties']);

		$this->setMembershipPrice($eStructure, $amount);

		$this->forgetSeed();

	}

	/** Ce que le bloc d'adhésion reçoit de `WidgetLib`, l'échéance et les permanences. */
	private function getMembership(\website\Website $eWebsite): array {
		return array_intersect_key($this->getUsed(WidgetLib::getMembership($eWebsite)), ['endAt' => TRUE, 'hasDuties' => TRUE]);
	}

	private function website(\structure\Structure $eStructure): \website\Website {

		$eWebsite = \website\WebsiteLib::getByStructure($eStructure);

		if($eWebsite->notEmpty()) {
			return $eWebsite;
		}

		$eWebsite = new \website\Website([
			'structure' => $eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain(['structure' => $eStructure])
		]);

		$fw = new \FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), ['internalDomain' => 'zztest'.uniqid()]);
		$eWebsite->build(\website\WebsiteLib::getPropertiesCreate(), [
			'name' => 'zzTest site'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('site refusé : '.json_encode($fw->get())));

		\website\WebsiteLib::create($eWebsite);

		return \website\WebsiteLib::getByStructure($eStructure);

	}

	private function webpage(\website\Website $eWebsite, string $url, string $content): \website\Webpage {

		$eWebpage = new \website\Webpage([
			'website' => $eWebsite,
			'template' => \reference\WebsiteTemplateLib::getByFqn('open'),
			'content' => $content,
			'status' => \website\Webpage::ACTIVE
		]);

		$fw = new \FailWatch();

		$eWebpage->build(\website\WebpageLib::getPropertiesCreate(), [
			'url' => $url,
			'title' => 'zzTest page'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('page refusée : '.json_encode($fw->get())));

		\website\WebpageLib::create($eWebpage);

		return $eWebpage;

	}

	private function join(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer): Producer {

		$eProducer = new Producer([
			'amap' => $eStructureAmap,
			'producer' => $eStructureProducer,
			'user' => $this->getUser(self::USER)
		]);

		$this->createProducer($eProducer, $this->getUser(self::USER));

		return $eProducer;

	}

	/** Ce que `WidgetLib` a préparé pour le widget, porté par sa fermeture. */
	private function getUsed(\Closure $widget): array {
		return new \ReflectionFunction($widget)->getClosureUsedVariables();
	}

	private function render(\Closure $widget): string {
		return $widget();
	}

}
?>
