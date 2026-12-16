<?php
namespace network;

/**
 * Une ferme qui se rattache à un réseau y a sa fiche, et la personne qui la rattache y est liée
 * (`ProducerLib::synchronizeAffiliation()`, appelée par `\structure\AffiliationLib::create()`).
 *
 * Décor : le réseau G3, sa ferme F1 et le groupe de formation G2 (`\structure\FixtureLib`). Les comptes sont semés
 * en `example.org`, administrateurs de F1 et membres du réseau, et tout se joue dans la transaction de
 * `TransactionTest`.
 *
 * Lancement : dev/test package=network file=Producer
 */
class ProducerTest extends \dev\TransactionTest {

	private \structure\Structure $eStructureNetwork;
	private \structure\Structure $eStructureEducation;
	private \structure\Structure $eStructureFarm;

	protected function getTransactionModel(): \ModuleModel {
		return Producer::model();
	}

	public function init(): void {

		$this->eStructureNetwork = \structure\StructureLib::getById(\structure\FixtureLib::G3);
		$this->eStructureEducation = \structure\StructureLib::getById(\structure\FixtureLib::G2);
		$this->eStructureFarm = \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	/**
	 * Chaque cas part d'un réseau sans fiche de ferme : la reprise des fiches (`migration/2026-11-22-sans-compte-tables-reprise.php`)
	 * donne la sienne à F1 dans G3 sur toute base où elle est jouée. Hors `ProducerLib`, qui refuse toute suppression ;
	 * la transaction de `TransactionTest` rend les fiches à la fin du cas.
	 */
	public function setUp(): void {

		parent::setUp();

		ProducerPerson::model()
			->whereProducer('IN', new ProducerModel()->select('id')->whereCommunity($this->eStructureNetwork)->getSql())
			->delete();

		Producer::model()
			->whereCommunity($this->eStructureNetwork)
			->delete();

	}

	/**
	 * Un compte qui administre F1 et appartient au groupe.
	 */
	private function createAssociate(string $name, \structure\Structure $eStructure, string $role = 'member'): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $name,
			'email' => 'zztest.network.producer.'.uniqid().'@example.org',
			'visibility' => \user\User::PUBLIC,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le domaine réservé et uniqid() assurent ce que build() vérifierait de l'adresse.
		\user\UserLib::create($eUser);

		// Hors build(), comme le pose `InviteLib::acceptMember()`.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructureFarm,
			'role' => \structure\RoleLib::getOne($this->eStructureFarm, 'admin'),
			'status' => \structure\Member::IN
		]));

		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, $role),
			'status' => \structure\Member::IN
		]));

		return $eUser;

	}

	private function affiliate(\user\User $eUser, \structure\Structure $eStructure): void {

		\structure\AffiliationLib::create(new \structure\Affiliation([
			'user' => $eUser,
			'structureProducer' => $this->eStructureFarm,
			'structureCommunity' => $eStructure
		]));

	}

	private function getProducers(\structure\Structure $eStructure): \Collection {

		return Producer::model()
			->select(Producer::getSelection())
			->whereCommunity($eStructure)
			->whereStructureProducer($this->eStructureFarm)
			->getCollection();

	}

	private function hasLink(\user\User $eUser, Producer $eProducer): bool {

		$ePerson = Person::model()
			->select(['id'])
			->whereCommunity($this->eStructureNetwork)
			->whereUser($eUser)
			->get();

		return ProducerPerson::model()
			->wherePerson($ePerson)
			->whereProducer($eProducer)
			->exists();

	}

	public function testAffiliationCreates(): void {

		$eUser = $this->createAssociate('Associé', $this->eStructureNetwork);

		$fw = new \FailWatch();

		$this->affiliate($eUser, $this->eStructureNetwork);

		$this->assertTrue($fw->ok(), 'le rattachement passe');

		$cProducer = $this->getProducers($this->eStructureNetwork);

		$this->assertEquals(1, $cProducer->count(), 'la ferme a sa fiche dans le réseau');

		$eProducer = $cProducer->first();

		$this->assertEquals($this->eStructureFarm['name'], $eProducer['name'], 'au nom de sa structure');
		$this->assertEquals(NULL, $eProducer['postcode'], 'sans rien d\'autre');
		$this->assertEquals(Producer::ACTIVE, $eProducer['status']);
		$this->assertTrue($this->hasLink($eUser, $eProducer), 'et la personne qui la rattache y est liée');

	}

	public function testSecondAssociate(): void {

		$eUser = $this->createAssociate('Premier associé', $this->eStructureNetwork);
		$eUserOther = $this->createAssociate('Second associé', $this->eStructureNetwork);

		$this->affiliate($eUser, $this->eStructureNetwork);
		$this->affiliate($eUserOther, $this->eStructureNetwork);

		$cProducer = $this->getProducers($this->eStructureNetwork);

		$this->assertEquals(1, $cProducer->count(), 'le second associé retrouve la fiche de la ferme');
		$this->assertTrue($this->hasLink($eUser, $cProducer->first()), 'le premier y reste lié');
		$this->assertTrue($this->hasLink($eUserOther, $cProducer->first()), 'le second y est lié');

	}

	public function testFormerProducerReturns(): void {

		$eUser = $this->createAssociate('Revenu', $this->eStructureNetwork);

		// Hors build() : le formulaire de la fiche arrive avec la mise en ligne 4, et le test veut une ferme ancienne
		// dont le réseau a corrigé le nom.
		$eProducerOld = new Producer([
			'community' => $this->eStructureNetwork,
			'name' => 'Nom corrigé par le réseau',
			'structureProducer' => $this->eStructureFarm
		]);

		ProducerLib::create($eProducerOld);

		// Une ferme naît active (`ProducerLib::create()`) : elle part ensuite du réseau, comme par « Retirer du réseau ».
		$eProducerOld['status'] = Producer::INACTIVE;
		ProducerLib::update($eProducerOld, ['status']);

		$this->affiliate($eUser, $this->eStructureNetwork);

		$cProducer = $this->getProducers($this->eStructureNetwork);

		$this->assertEquals(1, $cProducer->count(), 'la fiche ancienne est reprise');
		$this->assertEquals(Producer::ACTIVE, $cProducer->first()['status'], 'remise ACTIVE');
		$this->assertEquals('Nom corrigé par le réseau', $cProducer->first()['name'], 'avec le nom que le réseau lui a donné');

	}

	public function testNotNetwork(): void {

		$eUser = $this->createAssociate('Associé d\'un groupe', $this->eStructureEducation, 'student');

		$this->affiliate($eUser, $this->eStructureEducation);

		$this->assertTrue(\structure\AffiliationLib::isAffiliated($this->eStructureFarm, $this->eStructureEducation), 'le cas : la ferme est rattachée au groupe de formation');
		$this->assertTrue($this->getProducers($this->eStructureEducation)->empty(), 'un groupe de formation ne tient pas de fiche de ferme');

	}

	/**
	 * Une ferme saisie par le réseau, sans rattachement, active ou partie.
	 */
	private function createProducer(string $name, string $status = Producer::ACTIVE, \structure\Structure $eStructure = new \structure\Structure()): Producer {

		$eProducer = new Producer([
			'community' => $eStructure->empty() ? $this->eStructureNetwork : $eStructure,
			'name' => $name,
			'postcode' => '12000'
		]);

		// Hors build() : le test veut ces valeurs exactes, et une ferme d'un autre réseau que le formulaire ne crée pas.
		ProducerLib::create($eProducer);

		if($status === Producer::INACTIVE) {
			$eProducer['status'] = Producer::INACTIVE;
			ProducerLib::update($eProducer, ['status']);
		}

		return ProducerLib::getByIdForCommunity($eProducer['community'], $eProducer['id']);

	}

	private function createPerson(string $lastName): Person {

		$ePerson = new Person([
			'community' => $this->eStructureNetwork,
			'firstName' => 'Saisi',
			'lastName' => $lastName,
			'email' => NULL,
			'user' => new \user\User()
		]);

		// Hors build() : le test veut une fiche sans adresse ni ferme.
		PersonLib::create($ePerson);

		return PersonLib::getByIdForCommunity($this->eStructureNetwork, $ePerson['id']);

	}

	/**
	 * « Choisir » une ancienne ferme la fait revenir par `acceptRestore()`, pas par `acceptUpdate()`, qui n'écrit
	 * qu'une ferme active ; elle revient liée à la personne depuis laquelle on l'a choisie.
	 */
	public function testRestore(): void {

		$eProducer = $this->createProducer('zzTest Ancienne', Producer::INACTIVE);
		$ePerson = $this->createPerson('Choisit');

		$this->assertFalse($eProducer->acceptUpdate(), 'une ancienne ferme ne s\'écrit pas');
		$this->assertTrue($eProducer->acceptRestore(), 'elle revient');

		ProducerLib::restore($eProducer, $ePerson);

		$eProducerWritten = ProducerLib::getByIdForCommunity($this->eStructureNetwork, $eProducer['id']);

		$this->assertEquals(Producer::ACTIVE, $eProducerWritten['status'], 'active');
		$this->assertFalse($eProducerWritten->acceptRestore(), 'une ferme active ne revient pas deux fois');
		$this->assertTrue(ProducerPerson::model()->wherePerson($ePerson)->whereProducer($eProducer)->exists(), 'liée à la personne');

		$eStructureClosed = clone $this->eStructureNetwork;
		$eStructureClosed['status'] = \structure\Structure::CLOSED;

		$eProducerClosed = $this->createProducer('zzTest Réseau fermé', Producer::INACTIVE);
		$eProducerClosed['community'] = $eStructureClosed;

		$this->assertFalse($eProducerClosed->acceptRestore(), 'rien ne revient dans un réseau fermé');
		$this->assertFalse(new Producer(['community' => $eStructureClosed])->acceptCreate(), 'rien ne s\'y crée');

	}

	/**
	 * Le formulaire d'une ferme neuve nomme celle du réseau qui porte le même nom et le même code postal, sans la
	 * casse : l'active d'abord, une ancienne à défaut, jamais celle d'un autre réseau.
	 */
	public function testDuplicate(): void {

		$eProducerOld = $this->createProducer('zzTest le verger', Producer::INACTIVE);
		$this->createProducer('zzTest Le Verger', Producer::ACTIVE, \structure\StructureLib::getById(\structure\FixtureLib::G7));

		$eProducerNew = new Producer([
			'community' => $this->eStructureNetwork,
			'name' => 'ZZTEST LE VERGER',
			'postcode' => '12000'
		]);

		$this->assertTrue(ProducerLib::getDuplicate($eProducerNew)->is($eProducerOld), 'le cas : l\'ancienne, sans active du même nom, du seul réseau');

		$eProducerActive = $this->createProducer('zzTest Le Verger');

		$eProducerDuplicate = ProducerLib::getDuplicate($eProducerNew);

		$this->assertTrue($eProducerDuplicate->is($eProducerActive), 'l\'active passe devant l\'ancienne');
		$this->assertTrue($eProducerDuplicate['cPerson']->empty(), 'avec ses personnes, aucune ici');

		$eProducerNew['postcode'] = '12001';

		$this->assertTrue(ProducerLib::getDuplicate($eProducerNew)->empty(), 'pas un autre code postal');

	}

	/**
	 * « Ajouter une ferme » sur une fiche ne lie qu'une ferme active du même réseau, une seule fois, à une personne
	 * active.
	 */
	public function testProducerPerson(): void {

		$ePerson = $this->createPerson('Lie');

		$eProducer = $this->createProducer('zzTest À lier');
		$eProducerOld = $this->createProducer('zzTest Partie', Producer::INACTIVE);
		$eProducerOther = $this->createProducer('zzTest Ailleurs', Producer::ACTIVE, \structure\StructureLib::getById(\structure\FixtureLib::G7));

		$build = function(Producer $eProducer) use($ePerson): array {

			$fw = new \FailWatch();

			$eProducerPerson = new ProducerPerson(['person' => $ePerson]);
			$eProducerPerson->build(ProducerPersonLib::getPropertiesCreate(), ['producer' => (string)$eProducer['id']], new \PropertyList('create'));

			return [$eProducerPerson, $fw];

		};

		[, $fw] = $build($eProducerOther);
		$this->assertTrue($fw->has('ProducerPerson::producer.community'), 'une ferme d\'un autre réseau est refusée');

		[, $fw] = $build($eProducerOld);
		$this->assertTrue($fw->has('ProducerPerson::producer.community'), 'une ancienne ferme aussi');

		[$eProducerPerson, $fw] = $build($eProducer);
		$this->assertTrue($fw->ok(), 'une ferme active du réseau passe');

		ProducerPersonLib::create($eProducerPerson);

		[, $fw] = $build($eProducer);
		$this->assertTrue($fw->has('ProducerPerson::producer.duplicate'), 'une seule fois');

		$ePerson['status'] = Person::INACTIVE;

		$this->assertFalse(new ProducerPerson(['person' => $ePerson])->acceptCreate(), 'jamais à une personne partie');

	}

	/**
	 * Une fiche se relit dans le réseau de l'adresse : l'identifiant d'une fiche d'un autre réseau, pris dans une
	 * adresse ou un champ posté, rend une fiche vide (pages de l'annuaire, `producer.p.php`, `invite.p.php`).
	 */
	public function testReadInCommunity(): void {

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::G7);

		$eProducer = $this->createProducer('zzTest Relue');
		$ePerson = $this->createPerson('Relue');

		$this->assertTrue(ProducerLib::getByIdForCommunity($this->eStructureNetwork, $eProducer['id'])->notEmpty(), 'le cas : la ferme se relit dans son réseau');
		$this->assertTrue(ProducerLib::getByIdForCommunity($eStructureOther, $eProducer['id'])->empty(), 'pas dans un autre');

		$this->assertTrue(PersonLib::getByIdForCommunity($this->eStructureNetwork, $ePerson['id'])->notEmpty(), 'le cas : la personne se relit dans son réseau');
		$this->assertTrue(PersonLib::getByIdForCommunity($eStructureOther, $ePerson['id'])->empty(), 'pas dans un autre');

	}

	/**
	 * L'avertissement de doublon et l'autocomplétion ne nomment que les personnes du réseau, pas les anciens ; depuis la
	 * fiche d'une personne, l'autocomplétion ne propose pas les fermes qu'elle a déjà. La fiche de la ferme garde ses
	 * anciens.
	 */
	public function testActivePersonsAndLinkedFarms(): void {

		$eProducer = $this->createProducer('zzTest Personnes nommées');
		$eProducerOther = $this->createProducer('zzTest Personnes autre');

		$ePerson = $this->createPerson('Présente');
		$ePersonOld = $this->createPerson('Partie');

		ProducerPersonLib::create(new ProducerPerson(['person' => $ePerson, 'producer' => $eProducer]));
		ProducerPersonLib::create(new ProducerPerson(['person' => $ePersonOld, 'producer' => $eProducer]));

		$ePersonOld['status'] = Person::INACTIVE;
		PersonLib::update($ePersonOld, ['status']);

		$eProducerDuplicate = ProducerLib::getDuplicate(new Producer([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest Personnes nommées',
			'postcode' => '12000'
		]));

		$this->assertEquals([$ePerson['id']], $eProducerDuplicate['cPerson']->getIds(), 'le cas : le doublon ne nomme que la personne du réseau');

		$cProducer = ProducerLib::getForAutocomplete($this->eStructureNetwork, 'zzTest Personnes')['cProducer'];

		$this->assertEquals([$ePerson['id']], $cProducer[$eProducer['id']]['cPerson']->getIds(), 'l\'autocomplétion non plus');

		$cProducer = ProducerLib::getForAutocomplete($this->eStructureNetwork, 'zzTest Personnes', $ePerson)['cProducer'];

		$this->assertEquals([$eProducerOther['id']], $cProducer->getIds(), 'depuis sa fiche, ses fermes ne se proposent plus');

		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);
		ProducerLib::fillPersons($this->eStructureNetwork, $cProducer);

		$this->assertEquals(2, $cProducer[$eProducer['id']]['cPerson']->count(), 'la fiche de la ferme garde ses anciens');

	}

	/**
	 * Le champ « Ferme » montre trois fermes, celle qui porte exactement le nom tapé en tête, et compte les autres.
	 * `exact` se lit sur toutes les fermes qui répondent, montrées ou non : c'est lui qui retire « Créer « … » ».
	 */
	public function testAutocompleteThree(): void {

		// Le nom exact passe après les quatre autres par l'alphabet : « A » précède « z ».
		$names = ['Aa zzTest Champ', 'Ab zzTest Champ', 'Ac zzTest Champ', 'Ad zzTest Champ', 'zzTest Champ'];

		$cProducerCreated = new \Collection();

		foreach($names as $name) {
			$eProducer = $this->createProducer($name);
			$cProducerCreated[$name] = $eProducer;
		}

		$result = ProducerLib::getForAutocomplete($this->eStructureNetwork, 'zzTest Champ');

		$this->assertEquals(3, $result['cProducer']->count(), '5 fermes répondent, 3 sont rendues');
		$this->assertEquals(2, $result['others'], 'les 2 autres sont comptées');
		$this->assertTrue($result['cProducer']->first()->is($cProducerCreated['zzTest Champ']), 'la ferme au nom exact, cinquième par l\'alphabet, sort en tête');
		$this->assertEquals([$cProducerCreated['Aa zzTest Champ']['id'], $cProducerCreated['Ab zzTest Champ']['id']], array_slice($result['cProducer']->getIds(), 1), 'puis l\'ordre du nom');
		$this->assertTrue($result['exact'], 'et le nom exact est dit, que l\'alphabet aurait laissé hors des trois');

		$result = ProducerLib::getForAutocomplete($this->eStructureNetwork, 'ZZTEST CHAMP');

		$this->assertTrue($result['exact'], 'sans la casse');

		$result = ProducerLib::getForAutocomplete($this->eStructureNetwork, 'zzTest Cha');

		$this->assertFalse($result['exact'], 'un début de nom n\'est pas le nom');
		$this->assertEquals(2, $result['others'], 'et les fermes restent comptées');

		foreach(range(1, 21) as $position) {
			$this->createProducer('zzTest Liste '.str_pad((string)$position, 2, '0', STR_PAD_LEFT));
		}

		$result = ProducerLib::getForAutocomplete($this->eStructureNetwork, 'zzTest Liste');

		$this->assertEquals(18, $result['others'], 'plus de coupe à 20 : les 21 fermes sont comptées');

		$result = ProducerLib::getForAutocomplete($this->eStructureNetwork, '');

		$this->assertFalse($result['exact'], 'sans texte, aucun nom exact');
		$this->assertEquals(23, $result['others'], 'et toutes les fermes actives répondent');

	}

	/**
	 * Le conseiller retire du réseau une ferme non rattachée, par la route et par la roue de l'onglet Fermes. Une ferme
	 * rattachée, une ancienne, un réseau fermé et un autre réseau restent fermés au retrait.
	 */
	public function testAdvisorRetire(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		$eUserAdvisor = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.g3.conseiller@example.org')
			->get();

		$eProducer = $this->createProducer('zzTest Retirée');
		$eProducerOld = $this->createProducer('zzTest Ancienne', Producer::INACTIVE);

		$eUser = $this->createAssociate('Rattache', $this->eStructureNetwork);
		$this->affiliate($eUser, $this->eStructureNetwork);
		$eProducerLinked = ProducerLib::getByIdForCommunity($this->eStructureNetwork, $this->getProducers($this->eStructureNetwork)->first()['id']);

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::G7);
		$eProducerOther = $this->createProducer('zzTest Autre réseau', eStructure: $eStructureOther);

		\user\ConnectionLib::setOnline($eUserAdvisor);

		$this->assertFalse($this->eStructureNetwork->canManage(), 'le cas : le conseiller n\'administre pas le réseau');

		$html = $this->renderList();

		$this->assertTrue(str_contains($html, 'data-ajax="/network/producer:doUpdateStatus" post-id="'.$eProducer['id'].'"'), 'la roue de l\'onglet Fermes porte « Retirer du réseau » sous le conseiller');
		$this->assertFalse(str_contains($html, 'post-id="'.$eProducerLinked['id'].'"'), 'pas pour la ferme rattachée');

		$eStructureClosed = clone $this->eStructureNetwork;
		$eStructureClosed['status'] = \structure\Structure::CLOSED;

		$eProducerClosed = $this->createProducer('zzTest Réseau fermé');
		$eProducerClosed['community'] = $eStructureClosed;

		$this->assertTrue($eProducer->canUpdate() and $eProducer->acceptUpdateStatus(), 'le retrait est accepté sur une ferme active non rattachée');
		$this->assertFalse($eProducerLinked->acceptUpdateStatus(), 'refusé sur une ferme rattachée');
		$this->assertFalse($eProducerOld->acceptUpdateStatus(), 'sur une ancienne');
		$this->assertFalse($eProducerClosed->acceptUpdateStatus(), 'sous un réseau fermé');
		$this->assertFalse($eProducerOther->canUpdate(), 'et depuis un autre réseau');

		\user\ConnectionLib::setOnline($eUserInitial);

		$this->assertEquals(\NotExpectedAction::class, $this->executeRetire($eProducerLinked, $eUserAdvisor), 'la route refuse la ferme rattachée, qui part en se détachant');
		$this->assertEquals(\RedirectAction::class, $this->executeRetire($eProducer, $eUserAdvisor), 'la route retire la ferme sous le conseiller');
		$this->assertEquals(Producer::INACTIVE, ProducerLib::getByIdForCommunity($this->eStructureNetwork, $eProducer['id'])['status'], 'qui passe parmi les anciennes');

	}

	/**
	 * L'onglet Fermes : le logo suit le nom d'une ferme rattachée, dans la liste, sur sa fiche et dans l'autocomplétion,
	 * dont le texte repris reste le nom nu. Le filtre se pose dès qu'une ferme est ancienne, liste active vide comprise.
	 */
	public function testListLogoAndFilter(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.g3.conseiller@example.org')
			->get());

		$document = $this->getDocument($this->renderList());

		$this->assertEquals(NULL, $document->querySelector('.util-filter-options'), 'le cas : sans ferme ancienne, aucun filtre');

		$this->createProducer('zzTest Partie', Producer::INACTIVE);

		$document = $this->getDocument($this->renderList());

		$this->assertTrue($document->querySelector('.util-filter-options') !== NULL, 'une ferme ancienne pose le filtre, liste active vide comprise');

		$eProducer = $this->createProducer('zzTest Saisie');

		$eUser = $this->createAssociate('Logo', $this->eStructureNetwork);
		$this->affiliate($eUser, $this->eStructureNetwork);
		$eProducerLinked = $this->getProducers($this->eStructureNetwork)->first();

		$document = $this->getDocument($this->renderList());

		$link = fn(Producer $e) => $document->querySelector('a.util-button[href="'.ProducerUi::url($e).'"]');

		$this->assertTrue($link($eProducerLinked) !== NULL and PersonTest::hasLogo($link($eProducerLinked)->innerHTML), 'le nom d\'une ferme rattachée porte le logo');
		$this->assertFalse($link($eProducer) !== NULL and PersonTest::hasLogo($link($eProducer)->innerHTML), 'pas celui d\'une ferme saisie');

		$eProducerLinked = ProducerLib::getByIdForCommunity($this->eStructureNetwork, $eProducerLinked['id']);
		ProducerLib::fillLinked($this->eStructureNetwork, new \Collection([$eProducerLinked]));

		$this->assertTrue(PersonTest::hasLogo(new ProducerUi()->getTitle($eProducerLinked)), 'le titre de sa fiche aussi');

		$cProducer = ProducerLib::getForAutocomplete($this->eStructureNetwork, $eProducerLinked['name'])['cProducer'];
		$item = ProducerUi::getAutocomplete($cProducer->first());

		$this->assertTrue(PersonTest::hasLogo($item['itemHtml']), 'et l\'autocomplétion');
		$this->assertEquals($eProducerLinked['name'], $item['itemText'], 'dont le texte repris reste le nom nu');

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	/**
	 * L'onglet Fermes tel que `network/community.p.php` le prépare sur « Dans le réseau », sous la personne en ligne.
	 */
	private function renderList(): string {

		return new ProducerUi()->getList($this->eStructureNetwork, ProducerLib::getByCommunity($this->eStructureNetwork, Producer::ACTIVE), ProducerLib::countByCommunity($this->eStructureNetwork), Producer::ACTIVE);

	}

	private function getDocument(string $html): \Dom\HTMLDocument {

		return \Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

	}

	/**
	 * « Retirer du réseau » posté comme le navigateur, sous `$eUser` : la route rend sa redirection, ou la classe de ce
	 * qu'elle lève. Modèle de `accounting/account/test/AncillaryRoute.t.php`.
	 */
	private function executeRetire(Producer $eProducer, \user\User $eUser): string {

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		$_GET = [];
		$_POST = $_REQUEST = ['id' => (string)$eProducer['id'], 'status' => Producer::INACTIVE];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'network/producer:doUpdateStatus'), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	public function testNeverDeleted(): void {

		try {
			ProducerLib::delete(new Producer(['id' => 1]));
			$this->assertFail('une fiche de ferme ne se supprime pas');
		} catch(\UnsupportedException) {
			$this->assertPass();
		}

	}

}
?>
