<?php
namespace quotation;

/**
 * Une collecte qui ne vise que les fermes en bio.
 *
 * Ce qui s'y prouve :
 * 1. les fermes rattachées se gardent sur leur mode de production : en bio ou en conversion,
 *    oui ; en conventionnel ou sans production active, non. Une collecte « toutes » n'y change
 *    rien ;
 * 2. les réponses sans compte se gardent sur le mode qu'elles déclarent, une réponse qui n'en dit
 *    aucun n'étant pas en bio ; les adresses invitées restent visées tant qu'elles n'ont pas
 *    répondu, sauf qu'un département les écarte toujours ;
 * 3. le décompte du panneau d'ouverture suit le mode ;
 * 4. l'ouverture pose le mode posté, vise toutes les fermes sans lui et refuse une valeur hors de
 *    la liste ; la modification et les réglages du relevé l'ignorent ; un sous-groupe que le mode
 *    vide se refuse par un texte qui nomme le mode ;
 * 5. l'arrêt d'une collecte en bio n'arrête que ses fermes en bio ;
 * 6. la copie du gel ne retient que les lignes en bio, du réseau comme des fermes hors réseau ;
 * 7. le lien qui ne nomme aucune collecte ne donne pas une collecte en bio à une réponse qui s'est
 *    dite hors bio ou écrite sans mode, et la donne à une réponse neuve ;
 * 8. le panneau d'ouverture pose le mode une seule fois et la reprise le recoche ; le périmètre
 *    d'une collecte en bio le dit.
 *
 * Décor : `CommunityDecorTest`, dont les deux fermes qui contribuent ont un atelier de maraichage
 * en conventionnel. Le mode d'un atelier se change dans la transaction de la méthode.
 *
 * Lancement : dev/test package=quotation file=CollectOrganic
 */
class CollectOrganicTest extends CommunityDecorTest {

	const NOW = '2026-06-15 10:00:00';
	const ENDS_AT = '2026-06-14';

	const DEPARTMENT = '69';

	/**
	 * Le mode de l'atelier de maraichage d'une ferme du décor. Sans build() : il vérifierait les
	 * champs du formulaire des ateliers, alors que le cas ne règle que le mode.
	 */
	private function setOrganic(string $name, string $organic): void {

		\structure\Production::model()
			->whereStructure($this->producers[$name])
			->whereFqn('maraichage')
			->update(['organic' => $organic]);

	}

	/**
	 * Une réponse sans compte du Rhône. Sans build() : il vérifierait le nom, l'adresse et le code
	 * postal saisis au formulaire public, que le décor fixe lui-même, et refuserait le mode NULL
	 * d'une réponse écrite avant que le formulaire ne le demande.
	 */
	private function seedResponse(string $identity, ?string $organic): Response {

		$eResponse = new Response([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest bio '.$identity,
			'email' => 'zztest.bio.'.$identity.'@example.org',
			'legalPostcode' => '69003',
			'legalCountry' => \user\Country::model()->select(['id', 'code'])->whereCode('FR')->get(),
			'organic' => $organic,
		]);

		ResponseLib::create($eResponse);

		return $eResponse;

	}

	/** Une collecte du décor, réglée en mémoire sur le mode voulu, comme la ligne le porterait. */
	private function getCollect(string $organic, array $departments = [], string $endsAt = ''): Collect {

		$eCollect = $this->seedCollect(($endsAt === '') ? $this->tomorrow() : $endsAt, TRUE, 'zzTest collecte bio');
		$eCollect['organic'] = $organic;
		$eCollect['departments'] = $departments;

		return $eCollect;

	}

	private function tomorrow(): string {
		return new \DateTime(\Clock::date())->modify('+1 day')->format('Y-m-d');
	}

	/** Les identifiants des fermes rattachées que la collecte garde. */
	private function getScopeStructures(Collect $eCollect): array {

		[$cStructure] = CollectLib::applyScope($eCollect, ...CollectLib::getPopulations($this->eStructureNetwork));

		return $this->sorted($cStructure->getIds());

	}

	private function getProducerIds(string ...$names): array {
		return $this->sorted(array_map(fn(string $name) => $this->producers[$name]['id'], $names));
	}

	/**
	 * Une ouverture par le Lib, dont on garde le `FailWatch` et la collecte écrite. Le panneau poste
	 * toujours le périmètre et les filières.
	 */
	private function open(array $input): array {

		$fw = new \FailWatch();
		$eCollect = new Collect();

		try {
			$eCollect = CollectLib::open($this->eStructureNetwork, $input + [
				'name' => 'zzTest ouverture bio',
				'endsAt' => $this->tomorrow(),
				'scope' => CollectLib::SCOPE_ALL,
				'sectors' => SectorLib::getByCommunity($this->eStructureNetwork)->getIds(),
			]);
		} catch(\FailAction) {
		}

		return [$fw, $eCollect];

	}

	/**
	 * 1. Les fermes rattachées.
	 */
	public function testStructures(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setOrganic(self::NAME_PRODUCER_FIRST, \structure\Production::YES);

		$all = $this->getScopeStructures($this->getCollect(Collect::ALL));
		$this->assertTrue(in_array($this->producers[self::NAME_PRODUCER_SECOND]['id'], $all, TRUE), 'le témoin : une collecte « toutes » garde la ferme en conventionnel');

		$eCollectOrganic = $this->getCollect(Collect::YES);
		$this->assertEquals($this->getProducerIds(self::NAME_PRODUCER_FIRST), $this->getScopeStructures($eCollectOrganic), 'une collecte en bio ne garde que la ferme en bio');

		$this->setOrganic(self::NAME_PRODUCER_SECOND, \structure\Production::CONVERSION);
		$this->assertEquals($this->getProducerIds(self::NAME_PRODUCER_FIRST, self::NAME_PRODUCER_SECOND), $this->getScopeStructures($eCollectOrganic), 'la conversion compte comme du bio');

		// Une ferme sans production active n'a pas de mode : un identifiant sans atelier, pris au
		// sommet de `int32`, loin de la table.
		$eStructureBare = new \structure\Structure(['id' => 2147483001, 'department' => NULL]);
		[$cStructure] = CollectLib::applyScope($eCollectOrganic, new \Collection([$eStructureBare['id'] => $eStructureBare]), new \Collection(), new \Collection());
		$this->assertTrue($cStructure->empty(), 'une ferme sans production active n\'est pas en bio');

	}

	/**
	 * 2. Les réponses sans compte et les adresses invitées.
	 */
	public function testResponsesAndInvitations(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eResponseOrganic = $this->seedResponse('oui', Response::YES);
		$eResponseConventional = $this->seedResponse('non', Response::NO);
		$eResponseUnknown = $this->seedResponse('inconnu', NULL);

		$cInvitation = new \Collection([1 => new Invitation(['id' => 1])]);

		[$cStructure, $cResponseAll] = CollectLib::getPopulations($this->eStructureNetwork);

		[, $cResponse, $cInvitationScope] = CollectLib::applyScope($this->getCollect(Collect::ALL), $cStructure, $cResponseAll, $cInvitation);
		$this->assertTrue($cResponse->offsetExists($eResponseConventional['id']) and $cResponse->offsetExists($eResponseUnknown['id']), 'le témoin : une collecte « toutes » garde chaque réponse');

		[, $cResponse, $cInvitationScope] = CollectLib::applyScope($this->getCollect(Collect::YES), $cStructure, $cResponseAll, $cInvitation);
		$this->assertTrue($cResponse->offsetExists($eResponseOrganic['id']), 'une collecte en bio garde la réponse en bio');
		$this->assertFalse($cResponse->offsetExists($eResponseConventional['id']), 'elle écarte la réponse hors bio');
		$this->assertFalse($cResponse->offsetExists($eResponseUnknown['id']), 'et la réponse qui n\'a pas dit son mode');
		$this->assertEquals(1, $cInvitationScope->count(), 'l\'adresse invitée reste visée jusqu\'à sa réponse');

		[, $cResponse, $cInvitationScope] = CollectLib::applyScope($this->getCollect(Collect::YES, [self::DEPARTMENT]), $cStructure, $cResponseAll, $cInvitation);
		$this->assertTrue($cResponse->offsetExists($eResponseOrganic['id']), 'avec un département, la réponse en bio du Rhône reste');
		$this->assertTrue($cInvitationScope->empty(), 'et le département écarte l\'adresse invitée, comme sans le mode');

	}

	/**
	 * 3. Le décompte du panneau d'ouverture.
	 */
	public function testCountTargets(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->seedResponse('compte-oui', Response::YES);
		$this->seedResponse('compte-non', Response::NO);

		$this->assertEquals(4, CollectLib::countTargets($this->eStructureNetwork, new \Collection(), [], Collect::ALL), 'le témoin : toutes, deux fermes et deux réponses');
		$this->assertEquals(1, CollectLib::countTargets($this->eStructureNetwork, new \Collection(), [], Collect::YES), 'en bio, la seule réponse en bio');

		$this->setOrganic(self::NAME_PRODUCER_FIRST, \structure\Production::YES);

		$this->assertEquals(2, CollectLib::countTargets($this->eStructureNetwork, new \Collection(), [], Collect::YES), 'puis la ferme passée en bio');

	}

	/**
	 * 4. L'ouverture, la modification et les réglages.
	 */
	public function testOpen(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$fw, $eCollect] = $this->open([]);
		$this->assertTrue($fw->ok(), 'le témoin : une ouverture sans mode est acceptée');
		$this->assertEquals(Collect::ALL, CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id'])['organic'], 'et vise toutes les fermes');

		[$fw, $eCollect] = $this->open(['organic' => Collect::YES]);
		$this->assertTrue($fw->ok(), 'une ouverture en bio est acceptée');

		$eCollectOrganic = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);
		$this->assertEquals(Collect::YES, $eCollectOrganic['organic'], 'et la ligne porte le mode');

		[$fw] = $this->open(['organic' => 'no', 'name' => 'zzTest ouverture refusée']);
		$this->assertTrue($fw->has('Collect::organic.check'), 'une valeur hors de la liste est refusée');
		$this->assertEquals(0, Collect::model()->whereCommunity($this->eStructureNetwork)->whereName('zzTest ouverture refusée')->count(), 'et rien n\'est écrit');

		// La modification et les réglages du relevé construisent leurs listes : un mode posté n'y
		// entre pas, et la collecte reste en bio.
		$eCollectOrganic->build(CollectLib::getPropertiesUpdate(), ['name' => 'zzTest renommée', 'organic' => Collect::ALL]);
		$this->assertEquals(Collect::YES, $eCollectOrganic['organic'], 'la modification ignore le mode posté');

		// Les réglages non postés sont refusés, ce que ce `FailWatch` recueille : seul compte ici le mode.
		$fw = new \FailWatch();
		$eCollectOrganic->build(array_keys(CollectLib::SETTINGS), ['organic' => Collect::ALL]);
		$this->assertEquals(Collect::YES, $eCollectOrganic['organic'], 'les réglages du relevé aussi');

	}

	/**
	 * 4 bis. Un sous-groupe dont les fermes partagent leurs prix sans être en bio : c'est le mode qui
	 * vide le périmètre, et le refus le dit au lieu de prétendre qu'aucune ferme ne partage ses prix.
	 */
	public function testOpenSectionsWithoutOrganicFarm(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		// Sans build() : il vérifierait le nom saisi à l'écran, que le décor fixe lui-même. Le membre
		// du décor a rattaché les deux fermes, en conventionnel.
		$eSection = new \structure\Section(['structure' => $this->eStructureNetwork, 'name' => 'zzTest sous-groupe bio']);
		\structure\SectionLib::create($eSection);
		\structure\SectionLib::associateUser($eSection, $this->eUserMember);

		$eSectionEmpty = new \structure\Section(['structure' => $this->eStructureNetwork, 'name' => 'zzTest sous-groupe bio vide']);
		\structure\SectionLib::create($eSectionEmpty);

		$restricted = ['scope' => CollectLib::SCOPE_RESTRICTED, 'sections' => [$eSection['id']]];

		[$fw] = $this->open($restricted + ['organic' => Collect::ALL]);
		$this->assertTrue($fw->ok(), 'le témoin : le sous-groupe s\'ouvre pour toutes les fermes');

		[$fw] = $this->open($restricted + ['organic' => Collect::YES]);
		$this->assertTrue($fw->has('Collect::scopeOrganic'), 'en bio, le refus nomme le mode de production');
		$this->assertFalse($fw->has('Collect::scope'), 'et non le partage des prix');

		[$fw] = $this->open(['scope' => CollectLib::SCOPE_RESTRICTED, 'sections' => [$eSectionEmpty['id']], 'organic' => Collect::YES]);
		$this->assertTrue($fw->has('Collect::scope'), 'un sous-groupe sans ferme garde son refus, même en bio');

		// La première ferme passe dans le Rhône : le département garde alors une ferme du sous-groupe.
		$eStructureFirst = $this->producers[self::NAME_PRODUCER_FIRST];
		$eStructureFirst['legalPostcode'] = '69003';
		$eStructureFirst['legalCountry'] = \user\Country::model()->select(['id'])->whereCode('FR')->get();

		\structure\StructureLib::update($eStructureFirst, ['legalPostcode', 'legalCountry']);

		[$fw] = $this->open($restricted + ['departments' => [self::DEPARTMENT], 'organic' => Collect::ALL]);
		$this->assertTrue($fw->ok(), 'le témoin : le sous-groupe et le Rhône s\'ouvrent pour toutes les fermes');

		[$fw] = $this->open($restricted + ['departments' => [self::DEPARTMENT], 'organic' => Collect::YES]);
		$this->assertTrue($fw->has('Collect::scopeDepartmentsOrganic'), 'en bio avec un département, le refus nomme aussi le mode de production');

		$this->setOrganic(self::NAME_PRODUCER_FIRST, \structure\Production::YES);

		[$fw] = $this->open($restricted + ['organic' => Collect::YES]);
		$this->assertTrue($fw->ok(), 'le sous-groupe s\'ouvre en bio dès qu\'une de ses fermes l\'est');

	}

	/**
	 * 5. L'arrêt.
	 */
	public function testArrest(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setOrganic(self::NAME_PRODUCER_FIRST, \structure\Production::YES);

		[$fw, $eCollect] = $this->open(['organic' => Collect::YES]);

		if($this->assertDecorPresent($fw->ok(), 'une collecte en bio ouverte') === FALSE) {
			return;
		}

		CollectLib::arrest($eCollect);

		$eCollectArrested = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertEquals($this->getProducerIds(self::NAME_PRODUCER_FIRST), $this->sorted(array_keys($eCollectArrested['arrested'])), 'l\'arrêt ne retient que la ferme en bio');

		// Arrêtée, la collecte se lit sur ses fermes arrêtées, et ne relit plus le mode du jour.
		$this->setOrganic(self::NAME_PRODUCER_FIRST, \structure\Production::NO);
		$this->assertEquals($this->getProducerIds(self::NAME_PRODUCER_FIRST), $this->getScopeStructures($eCollectArrested), 'une ferme arrêtée reste, même passée en conventionnel');

	}

	/**
	 * 6. La copie du gel.
	 */
	public function testCollectRows(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setClock(self::NOW);

		// Une cotation du référentiel en saison au mois d'arrêt, que la grille de la collecte retient.
		$month = (int)mb_substr(self::ENDS_AT, 5, 2);

		$eQuotation = $this->getQuotationBaseInSeason($month);

		// Les fermes du décor n'ont pas de code postal : c'est cette réponse qui donne à une collecte
		// sans département celui où se lisent les fermes hors réseau.
		$this->seedResponse('releve', Response::YES);

		$this->setOrganic(self::NAME_PRODUCER_FIRST, \structure\Production::YES);
		$this->setOrganic(self::NAME_PRODUCER_SECOND, \structure\Production::YES);

		$eStructureFirst = $this->producers[self::NAME_PRODUCER_FIRST];
		$eStructureSecond = $this->producers[self::NAME_PRODUCER_SECOND];
		$eStructureOutsideOrganic = new \structure\Structure(['id' => 2147483001]);
		$eStructureOutsideConventional = new \structure\Structure(['id' => 2147483002]);

		$network = (string)$this->eStructureNetwork['id'];

		// La seconde ferme est en bio à l'arrêt, mais sa ligne du jour d'évaluation dit le
		// conventionnel : c'est ce jour-là que le relevé lit.
		$rows = [
			[$eStructureFirst, Reference::COMMUNITY, $network, ReferenceDaily::YES],
			[$eStructureSecond, Reference::COMMUNITY, $network, ReferenceDaily::NO],
			[$eStructureOutsideOrganic, Reference::DEPARTMENT, self::DEPARTMENT, ReferenceDaily::YES],
			[$eStructureOutsideConventional, Reference::DEPARTMENT, self::DEPARTMENT, ReferenceDaily::NO],
		];

		foreach($rows as [$eStructure, $level, $area, $organic]) {

			// `build()` ne vaut que pour un formulaire : cette table s'écrit par insertion de collection
			// dans le produit aussi.
			ReferenceDailyLib::create(new ReferenceDaily([
				'date' => self::ENDS_AT,
				'structure' => $eStructure,
				'response' => new Response(),
				'quotation' => $eQuotation,
				'type' => Reference::PRIVATE,
				'level' => $level,
				'area' => $area,
				'organic' => $organic,
				'membership' => FALSE,
				'active' => FALSE,
				'productPrice' => 3.0,
			]));

		}

		$getStructures = function(Collect $eCollect): array {

			$structures = [];

			foreach(ReferenceLib::getCollectRows($eCollect) as $eReferenceDaily) {
				$structures[] = $eReferenceDaily['structure']['id'];
			}

			return $this->sorted($structures);

		};

		$eCollectAll = $this->getCollect(Collect::ALL, endsAt: self::ENDS_AT);
		$this->assertEquals($this->sorted([$eStructureFirst['id'], $eStructureSecond['id'], 2147483001, 2147483002]), $getStructures($eCollectAll), 'le témoin : une collecte « toutes » copie les quatre lignes');

		$eCollectOrganic = $this->getCollect(Collect::YES, endsAt: self::ENDS_AT);
		$this->assertEquals($this->sorted([$eStructureFirst['id'], 2147483001]), $getStructures($eCollectOrganic), 'une collecte en bio ne copie que les lignes en bio, du réseau comme hors réseau');

	}

	/**
	 * 7. Le lien qui ne nomme aucune collecte.
	 */
	public function testForResponse(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$fw, $eCollectOrganic] = $this->open(['organic' => Collect::YES]);

		if($this->assertDecorPresent($fw->ok(), 'une collecte en bio ouverte') === FALSE) {
			return;
		}

		$getFor = function(Response $eResponse): ?int {

			$eCollect = CollectLib::getForResponse($this->eStructureNetwork, $eResponse->empty() ? $eResponse : ResponseLib::getByToken($eResponse['token']));

			return $eCollect->empty() ? NULL : $eCollect['id'];

		};

		$this->assertEquals($eCollectOrganic['id'], $getFor(new Response()), 'une réponse neuve prend la collecte en bio');
		$this->assertEquals($eCollectOrganic['id'], $getFor($this->seedResponse('lien-oui', Response::YES)), 'comme une réponse en bio');
		$this->assertEquals(NULL, $getFor($this->seedResponse('lien-inconnu', NULL)), 'une réponse écrite sans mode ne la prend pas, elle ne le dira plus');
		$this->assertEquals(NULL, $getFor($this->seedResponse('lien-non', Response::NO)), 'une réponse hors bio ne la prend pas');

	}

	/**
	 * 8. Les écrans : le choix du panneau d'ouverture, posé une fois et recoché par la reprise, et le
	 * périmètre d'une collecte en bio, qui le dit.
	 */
	public function testScreens(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$renderCreate = fn(Collect $eCollectFrom) => new CollectUi()->create(
			$this->eStructureNetwork,
			new \Collection(),
			[],
			SectorLib::getByCommunity($this->eStructureNetwork),
			FALSE,
			$eCollectFrom
		)->body;

		$checked = fn(string $body, string $value) => (bool)preg_match('/<input(?=[^>]*name="organic")(?=[^>]*value="'.$value.'")(?=[^>]*checked="checked")[^>]*>/', $body);

		$body = $renderCreate(new Collect());
		$this->assertEquals(2, substr_count($body, 'name="organic"'), 'le panneau pose le mode une fois, deux boutons et aucun champ caché');
		$this->assertTrue($checked($body, Collect::ALL), 'et coche « Tous » à l\'ouverture');

		[$fw, $eCollect] = $this->open(['organic' => Collect::YES]);

		if($this->assertDecorPresent($fw->ok(), 'une collecte en bio ouverte') === FALSE) {
			return;
		}

		$eCollectFrom = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$body = $renderCreate($eCollectFrom);
		$this->assertEquals(2, substr_count($body, 'name="organic"'), 'la reprise pose le mode une fois aussi');
		$this->assertTrue($checked($body, Collect::YES), 'et recoche celui de la collecte reprise');

		$this->assertEquals(
			\structure\StructureUi::getText($this->eStructureNetwork, 'sectionAll').' · fermes en agriculture biologique',
			CollectUi::getTargetLabel($this->eStructureNetwork, $eCollectFrom),
			'le périmètre d\'une collecte en bio le dit'
		);

		$eCollectFrom['organic'] = Collect::ALL;
		$this->assertEquals(\structure\StructureUi::getText($this->eStructureNetwork, 'sectionAll'), CollectUi::getTargetLabel($this->eStructureNetwork, $eCollectFrom), 'le témoin : celui d\'une collecte « toutes » ne dit rien du mode');

	}

}
?>
