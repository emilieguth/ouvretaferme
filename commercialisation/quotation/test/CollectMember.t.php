<?php
namespace quotation;

/**
 * Les collectes vues par un membre du réseau (lot membre-1 du chantier mercuriale des réseaux).
 *
 * Ce qui s'y prouve :
 * 1. un membre voit les collectes ouvertes, celles auxquelles une de ses fermes a répondu, et
 *    celles demandées aux fermes ou dont le relevé leur est parti, à la liste comme à la page
 *    d'une collecte ;
 * 2. la carte d'une collecte en cours dit ce qu'elle attend des fermes du lecteur, et porte un
 *    bouton de saisie par ferme attendue, sans aucun geste d'administration ;
 * 3. le rang d'une collecte terminée dit la réponse de ses fermes, arrêtées à la clôture ;
 * 4. la page d'une collecte terminée dit pourquoi elle n'a pas de prix, puis les rend un circuit à
 *    la fois, avec la position et l'écart de la ferme retenue, qu'une confirmation après la
 *    clôture ne déplace plus ;
 * 5. le prix propre d'une collecte gelée ne suit pas une pause posée après son arrêté.
 *
 * Décor : `CommunityDecorTest`, un réseau où le membre a rattaché trois fermes, dont une qui ne
 * transmet pas ses prix. Par nom : « deux », « retirée », « une ».
 *
 * Planche « mercuriale-reseaux-vue-membre »
 *
 * Lancement : dev/test package=quotation file=CollectMember
 */
class CollectMemberTest extends CommunityDecorTest {

	/**
	 * 1. Ce qu'un membre voit des collectes.
	 */
	public function testVisibility(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollectSilent = $this->seedCollect($this->shift('+10 days'), requested: FALSE, name: 'zzTest membre ouverte muette');
		$eCollectRequested = $this->seedCollect($this->shift('+10 days'), requested: TRUE, name: 'zzTest membre ouverte demandée');
		$eCollectClosed = $this->seedClosed('zzTest membre close muette', requested: FALSE);
		$eCollectReported = $this->seedClosed('zzTest membre close envoyée', requested: FALSE);

		$eCollectReported['reportedAt'] = \Clock::datetime();
		CollectLib::update($eCollectReported, ['reportedAt']);

		// Une collecte jamais demandée, à laquelle une ferme du membre a répondu par le lien que le
		// réseau a fait circuler, avant qu'elle ne se termine.
		$eCollectAnswered = $this->seedCollect($this->shift('+10 days'), requested: FALSE, name: 'zzTest membre close répondue');

		SubmissionLib::confirm($this->producers[self::NAME_PRODUCER_FIRST], new \Collection());

		CollectLib::close($eCollectAnswered);

		$data = $this->callRoute($this->eUserMember, $this->getPath());

		$this->assertEquals([\CommunityAction::class, 'collects', FALSE], [$data->action, $data->tab, $data->manage], 'un membre entre par les collectes');
		$this->assertEquals($this->sorted([$eCollectSilent['id'], $eCollectRequested['id']]), $this->sorted($data->cCollectOpen->getIds()), 'en cours, il voit les deux collectes, demandée ou non');
		$this->assertEquals($this->sorted([$eCollectReported['id'], $eCollectAnswered['id']]), $this->sorted($data->cCollectClosed->getIds()), 'terminée, celle dont le relevé est parti et celle où une de ses fermes a répondu');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath());

		foreach([$eCollectSilent, $eCollectRequested, $eCollectClosed, $eCollectReported, $eCollectAnswered] as $eCollect) {
			$this->assertTrue($data->cCollect->offsetExists($eCollect['id']), 'l\'administrateur voit « '.$eCollect['name'].' »');
		}

		foreach([
			[$eCollectClosed, \NotExistsAction::class],
			[$eCollectSilent, \CommunityAction::class],
			[$eCollectRequested, \CommunityAction::class],
			[$eCollectReported, \CommunityAction::class],
			[$eCollectAnswered, \CommunityAction::class],
		] as [$eCollect, $action]) {

			$data = $this->callRoute($this->eUserMember, $this->getPath().'/collecte/'.$eCollect['id']);

			$this->assertEquals($action, $data->action, 'la page de « '.$eCollect['name'].' » suit la même règle');

		}

		$data = $this->callRoute($this->eUserMember, $this->getPath().'/collecte/'.$eCollectRequested['id']);

		$this->assertFalse($data->manage, 'sans gestion');
		$this->assertFalse(isset($data->eCollect['cQuotationPublished']) or isset($data->cMember), 'et sans prix ni fermes du réseau tant qu\'elle est en cours');

		$h = new CollectUi()->getListMember($this->eStructureNetwork, new \Collection(), new \Collection());

		$this->assertDiffer('', $h, 'un réseau sans collecte visible le dit');
		$this->assertFalse(str_contains($h, 'community:openCollect'), 'sans geste');

	}

	/**
	 * 2. La carte d'une collecte en cours.
	 */
	public function testOpenCard(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];

		$eCollect = $this->seedCollect($this->shift('+10 days'), requested: TRUE, name: 'zzTest membre carte');

		[$eCollectRead, $h] = $this->readOpen($eCollect);

		$this->assertEquals(['scoped' => 3, 'concerned' => 2, 'answered' => 0, 'automatic' => 0, 'unquotable' => 0], $eCollectRead['userAnswers'], 'les trois fermes sont dans le périmètre, deux transmettent leurs prix, aucune n\'a répondu');
		$this->assertEquals($this->sorted([self::NAME_PRODUCER_FIRST, self::NAME_PRODUCER_SECOND]), $this->sorted($eCollectRead['cStructureAwaited']->getColumn('name')), 'la ferme qui ne transmet pas n\'est pas attendue');
		$this->assertTrue(str_contains($h, 'href="'.QuotationUi::url($first).'"') and str_contains($h, 'href="'.QuotationUi::url($second).'"'), 'un bouton par ferme attendue, vers la saisie de sa ferme');
		$this->assertFalse(str_contains($h, 'openCollect') or str_contains($h, 'requestCollect'), 'sans « Ouvrir une collecte », sans demande');

		SubmissionLib::confirm($first, new \Collection());

		[$eCollectRead, $h] = $this->readOpen($eCollect);

		$this->assertEquals([self::NAME_PRODUCER_SECOND], $eCollectRead['cStructureAwaited']->getColumn('name'), 'une ferme qui a répondu n\'est plus attendue');
		$this->assertFalse(str_contains($h, 'href="'.QuotationUi::url($first).'"'), 'son bouton part');
		$this->assertEquals(1, $eCollectRead['userAnswers']['answered'], 'et la bande la compte');

		\structure\AffiliationLib::setContribution($second, $this->eStructureNetwork, FALSE);

		[$eCollectRead, $h] = $this->readOpen($eCollect);

		$this->assertEquals([1, 1], [$eCollectRead['userAnswers']['concerned'], $eCollectRead['userAnswers']['answered']], 'une seule ferme attendue');
		$this->assertEquals([TRUE, \Clock::date()], [$eCollectRead['cStructureConcerned']->first()['answered'], substr($eCollectRead['cStructureConcerned']->first()['answeredAt'], 0, 10)], 'qui a répondu aujourd\'hui');
		$this->assertFalse(str_contains($h, 'href="'.QuotationUi::url($first).'"'), 'et n\'a plus rien à saisir');

		\structure\AffiliationLib::setContribution($second, $this->eStructureNetwork, TRUE);
		\structure\AffiliationLib::setContribution($first, $this->eStructureNetwork, FALSE);

		[$eCollectRead, $h] = $this->readOpen($eCollect);

		$this->assertFalse($eCollectRead['cStructureConcerned']->first()['answered'], 'l\'autre ferme seule n\'a pas répondu');
		$this->assertTrue(str_contains($h, 'href="'.QuotationUi::url($second).'"'), 'et garde son bouton de saisie');

		\structure\AffiliationLib::setContribution($second, $this->eStructureNetwork, FALSE);

		[$eCollectRead] = $this->readOpen($eCollect);

		$this->assertEquals([3, 0], [$eCollectRead['userAnswers']['scoped'], $eCollectRead['userAnswers']['concerned']], 'aucune ferme ne transmet : elles sont dans le périmètre, aucune n\'est attendue');

		$eCollectAlone = $this->seedCollect($this->shift('+10 days'), requested: TRUE, name: 'zzTest membre sans ferme');

		CollectLib::fillAnswersUser(new \Collection([$eCollectAlone['id'] => $eCollectAlone]), new \Collection());

		$h = new CollectUi()->getOpen($this->eStructureNetwork, new \Collection([$eCollectAlone['id'] => $eCollectAlone]), FALSE);

		$this->assertEquals(1, substr_count($h, 'href='), 'un lecteur sans ferme dans le réseau n\'a que le lien de la collecte, aucun bouton de saisie');

	}

	/**
	 * 2 bis. Une ferme que la saisie refuse (`Structure::acceptQuotation()`, ici sans production
	 * cotée) n'est pas attendue : aucun bouton de saisie pour le membre, qui la déclare s'il la gère,
	 * et le gestionnaire la liste sans la compter.
	 */
	public function testStructureWithoutProductionIsNotAwaited(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$second = $this->producers[self::NAME_PRODUCER_SECOND];

		$eCollect = $this->seedCollect($this->shift('+10 days'), requested: TRUE, name: 'zzTest membre sans production');

		$cProduction = \structure\Production::model()
			->select(['id', 'structure'])
			->whereStructure($second)
			->getCollection();

		foreach($cProduction as $eProduction) {
			\structure\ProductionLib::delete($eProduction);
		}

		$this->forgetMemoization();

		[$eCollectRead] = $this->readOpen($eCollect);

		$this->assertEquals(['scoped' => 3, 'concerned' => 1, 'answered' => 0, 'automatic' => 0, 'unquotable' => 1], $eCollectRead['userAnswers'], 'les trois fermes sont dans le périmètre, une seule est attendue');
		$this->assertEquals([self::NAME_PRODUCER_FIRST], $eCollectRead['cStructureAwaited']->getColumn('name'), 'la ferme sans production n\'est pas attendue');
		$this->assertEquals([[$second['id']], [TRUE]], [$eCollectRead['cStructureUndeclared']->getIds(), $eCollectRead['cStructureUndeclared']->getColumn('manageable')], 'elle est à déclarer, par le membre qui la gère');
		$this->assertTrue($eCollectRead['cStructureDeclarable']->empty(), 'une autre ferme du membre est attendue : la carte lui propose la saisie, pas la déclaration');

		$cProduction = \structure\Production::model()
			->select(['id', 'structure'])
			->whereStructure('IN', [$this->producers[self::NAME_PRODUCER_FIRST], $this->producers[self::NAME_PRODUCER_SILENT]])
			->getCollection();

		foreach($cProduction as $eProduction) {
			\structure\ProductionLib::delete($eProduction);
		}

		$this->forgetMemoization();

		[$eCollectRead] = $this->readOpen($eCollect);

		$this->assertEquals(['scoped' => 3, 'concerned' => 0, 'answered' => 0, 'automatic' => 0, 'unquotable' => 3], $eCollectRead['userAnswers'], 'aucune des trois fermes n\'a de production');
		$this->assertEquals(3, $eCollectRead['cStructureDeclarable']->count(), 'les trois sont à déclarer, le membre les gère toutes');

		[$cMember] = CollectLib::getPopulations($this->eStructureNetwork, $eCollect);

		$this->assertEquals([FALSE, FALSE], [$cMember[$second['id']]['contributes'], $cMember[$second['id']]['quotable']], 'le gestionnaire la liste, sans contribution, marquée faute de production');

	}

	/**
	 * 3. Le rang d'une collecte terminée.
	 *
	 * La clôture arrête les fermes attendues : chaque cas se pose avant elle, sur sa collecte.
	 */
	public function testClosedRow(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];

		SubmissionLib::confirm($first, new \Collection());

		$eCollect = $this->seedClosed('zzTest membre rang', requested: TRUE);

		[$answers, $render] = $this->readClosed($eCollect);

		$this->assertEquals([2, 1], [$answers['concerned'], $answers['answered']], 'une ferme sur les deux attendues a répondu');
		$this->assertFalse(str_contains($render, 'from='), 'sans reprise de la collecte, qui est un geste du réseau');

		\structure\AffiliationLib::setContribution($second, $this->eStructureNetwork, FALSE);

		[$answers] = $this->readClosed($eCollect);

		$this->assertEquals([2, 1], [$answers['concerned'], $answers['answered']], 'une ferme qui ne transmet plus ses prix après la clôture reste attendue');

		[$answers] = $this->readClosed($this->seedClosed('zzTest membre rang seule', requested: TRUE));

		$this->assertEquals([1, 1], [$answers['concerned'], $answers['answered']], 'la seule ferme attendue a répondu');

		\structure\AffiliationLib::setContribution($first, $this->eStructureNetwork, FALSE);

		[$answers] = $this->readClosed($this->seedClosed('zzTest membre rang hors périmètre', requested: TRUE));

		$this->assertEquals(0, $answers['concerned'], 'aucune ferme attendue : hors périmètre');

		\structure\AffiliationLib::setContribution($second, $this->eStructureNetwork, TRUE);

		[$answers] = $this->readClosed($this->seedClosed('zzTest membre rang sans réponse', requested: TRUE));

		$this->assertEquals([1, 0], [$answers['concerned'], $answers['answered']], 'la ferme attendue n\'a pas répondu');

	}

	/**
	 * 4. La page d'une collecte terminée.
	 */
	public function testClosedPage(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];

		$eCollect = $this->seedClosed('zzTest membre page', requested: TRUE);

		$data = $this->readPage($eCollect);

		$this->assertEquals([NULL, 0], [$data->eCollect['answered'], $data->eCollect['cQuotationPublished']->count()], 'terminée et pas encore gelée, la collecte n\'a pas de prix');
		$this->assertEquals($second['id'], $data->eCollect['eStructureOwn']['id'], 'sans réponse, la position se mesure sur la première ferme attendue par nom');

		SubmissionLib::confirm($first, new \Collection());

		$data = $this->readPage($eCollect);

		$this->assertEquals($second['id'], $data->eCollect['eStructureOwn']['id'], 'une confirmation après la clôture n\'entre plus dans la collecte');

		$eCollect = $this->seedClosed('zzTest membre page répondue', requested: TRUE);

		$data = $this->readPage($eCollect);

		$this->assertEquals($first['id'], $data->eCollect['eStructureOwn']['id'], 'la ferme qui a répondu avant la clôture passe devant');

		$eQuotation = $this->freeze($eCollect, [Reference::PRIVATE]);

		$this->seedOwnPrice($first, $eQuotation, $eCollect->getValuationDate(), 11.0);

		$data = $this->readPage($eCollect);

		$this->assertFalse($data->contributor, 'un adhérent dont aucune ferme ne déclare ses prix n\'a ni la fourchette ni sa position, sans que le groupe ait rien à régler');
		$this->assertEquals([NULL, NULL], [
			$data->eCollect['cQuotationPublished'][$eQuotation['id']]['resultPrivate']['min'],
			$data->eCollect['cQuotationPublished'][$eQuotation['id']]['resultPrivate']['max'],
		], 'la fourchette ne descend pas à la page');
		$this->assertEquals($first['id'], $data->eCollect['eStructureInput']['id'], 'et la carte qui l\'invite à les déclarer mène à la saisie de la ferme retenue');

		// `SubmissionLib::isContributor()` demande un prix récent, que `seedOwnPrice()` vient de
		// poser, et une déclaration validée, que marque `hasQuotation`.
		$eFeature = \structure\FeatureLib::readByStructure($first);
		$eFeature['hasQuotation'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasQuotation']);

		$this->forgetMemoization();

		$data = $this->readPage($eCollect);

		$this->assertTrue($data->contributor, 'dès qu\'une de ses fermes déclare ses prix, l\'adhérent lit le détail');
		$this->assertTrue(
			$data->eCollect['cQuotationPublished'][$eQuotation['id']]['resultPrivate']['min'] !== NULL and
			$data->eCollect['cQuotationPublished'][$eQuotation['id']]['resultPrivate']['max'] !== NULL,
			'avec sa fourchette'
		);

		$this->assertEquals([Reference::PRIVATE, [$eQuotation['id']]], [$data->eCollect['type'], $data->eCollect['cQuotationPublished']->getIds()], 'gelée, la page rend le circuit publié');
		$this->assertEquals([11.0, 10.0, 0.1], [
			$data->eCollect['cQuotationPublished'][$eQuotation['id']]['ownPrivate'],
			$data->eCollect['cQuotationPublished'][$eQuotation['id']]['reference']['price'],
			round($data->eCollect['cQuotationPublished'][$eQuotation['id']]['deviation'], 4),
		], 'le prix propre de la ferme, à la date de valorisation, se compare au prix de la collecte');

		$h = $this->renderPage($data);

		$this->assertFalse(str_contains($h, '?type='), 'un seul circuit publié : pas de lien vers un autre');
		$this->assertFalse(str_contains($h, new PanelUi()->getVeil()), 'un lecteur qui y a droit lit la position et l\'écart');
		$this->assertFalse(str_contains($h, 'sendReport') or str_contains($h, 'export'), 'sans envoi, sans téléchargement');

		$this->assertEquals(Reference::PRIVATE, $this->readPage($eCollect, Reference::PRO)->eCollect['type'], 'un circuit forgé que la collecte ne publie pas ramène au circuit publié');

	}

	/**
	 * 4 bis. L'invitation à transmettre ses prix mène à une ferme rattachée au groupe dont la page des
	 * prix s'ouvre au lecteur (`Structure::canManage()`, `Structure::acceptQuotation()`), et
	 * disparaît quand aucune ne le peut. Les productions se retirent après la clôture, qui a arrêté
	 * les deux fermes qui transmettent : la position se mesure toujours sur « deux ».
	 */
	public function testReciprocityLeadsToQuotableStructure(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];
		$silent = $this->producers[self::NAME_PRODUCER_SILENT];

		$eCollect = $this->seedClosed('zzTest membre invitation', requested: TRUE);

		$this->deleteProductions([$second]);

		$data = $this->readPage($eCollect);

		$this->assertEquals([$second['id'], $first['id']], [$data->eCollect['eStructureOwn']['id'], $data->eCollect['eStructureInput']['id']], 'la ferme de la position n\'a plus de production cotée : l\'invitation mène à celle qui transmet déjà au groupe, devant « retirée » que le nom placerait avant');

		\structure\AffiliationLib::deleteByStructures($first, $this->eStructureNetwork);

		$data = $this->readPage($eCollect);

		$this->assertEquals([FALSE, $silent['id']], [$data->eCollect['cStructureUser'][$first['id']]['affiliated'], $data->eCollect['eStructureInput']['id']], 'sortie du groupe, ses prix ne rouvriraient pas le détail : l\'invitation mène à la ferme rattachée qui ne transmet pas encore');

		$this->deleteProductions([$silent]);

		$data = $this->readPage($eCollect);

		$this->assertEquals([TRUE, TRUE], [$data->eCollect['eStructureOwn']->notEmpty(), $data->eCollect['eStructureInput']->empty()], 'aucune ferme rattachée du membre ne peut saisir ses prix : pas d\'invitation, la position reste mesurée');

	}

	public function testClosedPageTwoCircuits(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosed('zzTest membre circuits', requested: TRUE);

		$eQuotation = $this->freeze($eCollect, [Reference::PRIVATE, Reference::PRO]);

		$data = $this->readPage($eCollect);

		$this->assertEquals(Reference::PRIVATE, $data->eCollect['type'], 'la vente directe est le circuit par défaut');

		$h = $this->renderPage($data);

		$this->assertTrue(str_contains($h, 'href="'.CollectUi::url($this->eStructureNetwork, $eCollect).'?type='.Reference::PRO.'"'), 'deux circuits publiés : un lien mène à l\'autre circuit');

		$data = $this->readPage($eCollect, Reference::PRO);

		$this->assertEquals(Reference::PRO, $data->eCollect['type'], 'le circuit demandé est rendu');

	}

	/**
	 * Collecte, le tableur et Régions sont à l'administrateur : le membre n'a ni leur adresse ni leur rangée.
	 */
	public function testReadingsAreForTheAdmin(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedClosed('zzTest membre lectures', requested: TRUE);

		$eQuotation = $this->freeze($eCollect, [Reference::PRIVATE]);

		foreach(['/participants', '/tableur', '/regions', '/regions/'.QuotationSetting::COUNTRY_SPLIT] as $suffix) {

			$data = $this->callRoute($this->eUserMember, $this->getPath().'/collecte/'.$eCollect['id'].$suffix);

			$this->assertEquals(\NotAllowedAction::class, $data->action, 'l\'onglet '.$suffix.' est refusé au membre');

		}

		// La bande de la collecte se choisit sur ce que la page prépare : la rangée des lectures
		// sur `reading`, le compteur et les portes de l'administrateur sur `counts` et `remindable`.
		$data = $this->readPage($eCollect);

		$this->assertEquals(
			[FALSE, FALSE, FALSE, FALSE],
			[$data->manage, isset($data->reading), $data->eCollect->offsetExists('counts'), $data->eCollect->offsetExists('remindable')],
			'la page du membre ne prépare ni la rangée des lectures ni le compteur ni les portes de l\'administrateur'
		);

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id']);

		$this->assertEquals([\CommunityAction::class, 'results'], [$data->action, $data->reading], 'l\'administrateur ouvre une collecte terminée sur ses résultats');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id'].'/participants');

		$this->assertEquals([\CommunityAction::class, 'participants'], [$data->action, $data->reading], 'et lit sa population sur l\'onglet Collecte');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id'].'/tableur');

		$this->assertEquals(\XlsxAction::class, $data->action, 'le tableur se télécharge');

	}

	/**
	 * 5. Une pause posée le jour de l'arrêté, après lui, porte la date d'évaluation alors que le
	 * prix est déjà dans le relevé : la ferme garde sa position.
	 */
	public function testPauseAfterArrestKeepsOwnPrice(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];

		$eCollect = $this->seedCollect($this->shift('+10 days'), requested: TRUE, name: 'zzTest membre pause après arrêté');

		SubmissionLib::confirm($first, new \Collection());

		CollectLib::close($eCollect);

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$eQuotation = $this->freeze($eCollect, [Reference::PRIVATE]);

		$date = $eCollect->getValuationDate();

		$this->seedOwnPrice($first, $eQuotation, $date, 11.0);

		$data = $this->readPage($eCollect);

		$this->assertEquals($first['id'], $data->eCollect['eStructureOwn']['id'], 'le décor : la position se mesure sur la ferme qui a répondu');
		$this->assertEquals(11.0, $data->eCollect['cQuotationPublished'][$eQuotation['id']]['ownPrivate'], 'le témoin : sans pause, la ferme a son prix');

		$this->setClock(date('Y-m-d', strtotime($date.' +'.QuotationSetting::REFERENCE_DELAY.' days')).' 12:00:00');

		PauseLib::setPaused($first, $eQuotation, TRUE);

		$this->assertEquals($date, PauseLib::getByStructure($first)[$eQuotation['id']], 'le décor : la pause porte la date d\'évaluation');

		$data = $this->readPage($eCollect);

		$this->assertEquals(11.0, $data->eCollect['cQuotationPublished'][$eQuotation['id']]['ownPrivate'], 'le relevé est figé : la pause posée après son arrêté ne retire pas le prix de la ferme');

	}

	private function seedClosed(string $name, bool $requested): Collect {

		$eCollect = $this->seedCollect($this->shift('+10 days'), requested: $requested, name: $name);

		CollectLib::close($eCollect);

		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

	}

	/**
	 * Les prix gelés d'une collecte, sur une cotation de base : un prix de 10 € de 8 à 12 €, sur
	 * cinq producteurs.
	 */
	private function freeze(Collect $eCollect, array $types): Quotation {

		$eQuotation = $this->getQuotationBaseActive();

		$result = ['n' => 5, 'price' => 10.0, 'median' => 10.0, 'min' => 8.0, 'max' => 12.0, 'lowest' => 6.0, 'highest' => 15.0];

		$eQuotation['resultPrivate'] = in_array(Reference::PRIVATE, $types, TRUE) ? $result : NULL;
		$eQuotation['resultPro'] = in_array(Reference::PRO, $types, TRUE) ? $result : NULL;

		CollectPriceLib::freezeCollect($eCollect, [(string)$eCollect['community']['id'] => [Reference::ALL => new \Collection([$eQuotation['id'] => $eQuotation])]], FALSE);

		// Les compteurs du gel s'écrivent comme `CollectLib::freezeCollect()` les écrit, méthode
		// privée que le cron appelle : seuls comptent ici leur présence et leurs valeurs.
		$eCollect['answered'] = 1;
		$eCollect['total'] = 2;
		$eCollect['pricesByZone'] = TRUE;

		Collect::model()
			->select(['answered', 'total', 'pricesByZone'])
			->update($eCollect);

		return $eQuotation;

	}

	private function seedOwnPrice(\structure\Structure $eStructureProducer, Quotation $eQuotation, string $date, float $price): void {

		SuggestionLib::create(new Suggestion([
			'structure' => $eStructureProducer,
			'quotation' => $eQuotation,
			'type' => Suggestion::PRIVATE,
			'startsAt' => $date,
			'endsAt' => $date,
			'price' => $price,
		]));

	}

	/**
	 * La collecte en cours telle que la liste du membre la prépare, et sa carte.
	 */
	private function readOpen(Collect $eCollect): array {

		$data = $this->callRoute($this->eUserMember, $this->getPath());

		$h = new CollectUi()->getOpen($this->eStructureNetwork, $data->cCollectOpen, FALSE);

		return [$data->cCollectOpen[$eCollect['id']], $h];

	}

	/**
	 * La réponse des fermes du lecteur à une collecte terminée, telle que la liste du membre la
	 * prépare, et le rang de la liste.
	 */
	private function readClosed(Collect $eCollect): array {

		$data = $this->callRoute($this->eUserMember, $this->getPath());

		$h = new CollectUi()->getClosed($this->eStructureNetwork, $data->cCollectClosed, FALSE);

		return [$data->cCollectClosed[$eCollect['id']]['userAnswers'], $h];

	}

	private function readPage(Collect $eCollect, ?string $type = NULL): \stdClass {
		return $this->callRoute($this->eUserMember, $this->getPath().'/collecte/'.$eCollect['id'], ($type === NULL) ? [] : ['type' => $type]);
	}

	private function renderPage(\stdClass $data): string {
		return new CollectUi()->getPageMember($this->eStructureNetwork, $data->eCollect, $data->contributor, $data->eCommunity['quotationMinimum']);
	}

	private function deleteProductions(array $structures): void {

		$cProduction = \structure\Production::model()
			->select(['id', 'structure'])
			->whereStructure('IN', $structures)
			->getCollection();

		foreach($cProduction as $eProduction) {
			\structure\ProductionLib::delete($eProduction);
		}

		$this->forgetMemoization();

	}

	private function shift(string $modifier): string {
		return date('Y-m-d', \Clock::shift($modifier));
	}

}
?>
