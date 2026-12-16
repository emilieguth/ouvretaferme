<?php
namespace structure;

/**
 * Le droit de consultation de la synthèse comptable, et surtout ses bornes.
 *
 * `accountingAnalyze` ouvre la synthèse et ses documents à qui n'a aucun accès comptable. Sa valeur
 * tient à ce qu'il n'ouvre **que** cela : il n'implique pas canObserveAccounting(), donc les cent
 * soixante-dix-neuf gardes comptables du dépôt continuent de le refuser sans avoir été relues une
 * par une. Ce fichier éprouve les deux moitiés, l'ouverture et la fermeture.
 *
 * Aucune écriture en base. Le membre connecté est injecté dans le cache de MemberLib par réflexion,
 * comme AccountingRightsTest : la chaîne réelle est parcourue (Structure::canAnalyzeAccounting →
 * isRole → Member::isRole → Role) sans créer de rôle ni toucher au cache Redis de RoleLib.
 *
 * Lancement : dev/test package=structure file=AccountingAnalyzeRights
 */
class AccountingAnalyzeRightsTest extends \Test {

	/** Structure de référence, la même que les tests d'API */
	const STRUCTURE = FixtureLib::F1;

	protected Structure $eStructure;

	/** Un identifiant par jeu de droits : MemberLib::$cMemberOnline est indexé par utilisateur */
	private int $userId = 910000;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;
	private \Closure $enabledInitial;

	public function init(): void {

		$this->eStructure = Structure::model()
			->select(Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : sème le décor par structure/configure/fixtureAi write=1, ou importe la copie de production pour une structure réelle');
		}

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Ce fichier éprouve où mène la section Gestion, pas l'entrée de la structure : le tableau de
	 * bord, qui passe devant toutes les sections quand son drapeau est ouvert, est fermé ici.
	 */
	public function setUp(): void {

		$this->enabledInitial = \dashboard\DashboardSetting::$enabled;

		\dashboard\DashboardSetting::$enabled = fn(Structure $eStructure): bool => FALSE;

	}

	public function tearDown(): void {

		\dashboard\DashboardSetting::$enabled = $this->enabledInitial;

	}

	/** Les caches sont des propriétés de processus : la transaction ne les annule pas. */
	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	private static function getMemberCache(): \ReflectionProperty {

		$property = new \ReflectionProperty(MemberLib::class, 'cMemberOnline');

		return $property;

	}

	private function connectAs(string $accounting, bool $accountingAnalyze = FALSE, bool $admin = FALSE, array $rights = []): Structure {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new Member([
			'structure' => $this->eStructure['id'],
			// urlFinancialYear() lit l'exercice affiché sur le membre : sans lui, getAccountingUrl()
			// tombe sur une clé absente que le produit fournit toujours
			'role' => new Role($rights + [
				'admin' => $admin,
				'fqn' => NULL,
				'accounting' => $accounting,
				'accountingAnalyze' => $accountingAnalyze,
				'accountingProof' => FALSE,
				'selling' => FALSE,
				'planning' => Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, $property->getValue() + [
			$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember]),
		]);

		return $this->eStructure;

	}

	/** Le contrôle sait-il distinguer ? Sans le droit, la synthèse reste fermée. */
	public function testWithoutTheRightTheOverviewIsClosed(): void {

		$eStructure = $this->connectAs(Role::DENIED);

		$this->assertFalse($eStructure->canAnalyzeAccounting(), 'sans le droit : ne consulte pas la synthèse');
		$this->assertFalse($eStructure->canAnalyzeAccounting(), 'sans le droit : la synthèse est fermée');
		$this->assertFalse($eStructure->assertAccounting(), 'sans le droit : la section Gestion ne s\'affiche pas');

	}

	/** Le droit ouvre la synthèse, et la section de menu qui y mène. */
	public function testTheRightOpensTheOverview(): void {

		$eStructure = $this->connectAs(Role::DENIED, accountingAnalyze: TRUE);

		$this->assertTrue($eStructure->canAnalyzeAccounting(), 'le droit est reconnu');
		$this->assertTrue($eStructure->canAnalyzeAccounting(), 'la synthèse et ses documents sont ouverts');
		$this->assertTrue($eStructure->assertAccounting(), 'la section Gestion s\'affiche');

	}

	/**
	 * La borne, et c'est le cœur du fichier : le droit n'ouvre rien d'autre.
	 *
	 * canObserveAccounting() reste faux, donc tout écran gardé par lui ou par
	 * canManageAccounting() refuse — la précomptabilité, la banque, les cahiers de caisse, le livre
	 * journal, les immobilisations, les déclarations de TVA, la tenue des exercices.
	 */
	public function testTheRightOpensNothingElse(): void {

		$eStructure = $this->connectAs(Role::DENIED, accountingAnalyze: TRUE);

		$this->assertFalse($eStructure->canObserveAccounting(), 'ne consulte pas la comptabilité');
		$this->assertFalse($eStructure->canManageAccounting(), 'ne tient pas la comptabilité');
		$this->assertFalse($eStructure->canAccounting(), 'n\'entre pas dans la porte comptable ordinaire');
		$this->assertFalse($eStructure->canManage(), 'n\'administre pas');
		$this->assertFalse($eStructure->canSelling(), 'ne voit pas la commercialisation');

	}

	/**
	 * canAccounting() ne doit pas s'élargir : il décide aussi qu'une facture de vente est lisible
	 * (selling\Invoice::canRead()). L'y mettre ouvrirait les factures à qui ne doit voir que la
	 * synthèse, et ce test tombe si quelqu'un le fait.
	 */
	public function testTheRightDoesNotOpenSellingInvoices(): void {

		$eStructure = $this->connectAs(Role::DENIED, accountingAnalyze: TRUE);

		$eInvoice = new \selling\Invoice(['structure' => $eStructure]);

		$this->assertFalse($eInvoice->canRead(), 'une facture de vente reste fermée');

	}

	/**
	 * La section Gestion mène là où le droit permet d'aller.
	 *
	 * getAccountingUrl() rendait les factures d'achat pour tout le monde : la page d'accueil et le
	 * bouton « Gestion » envoyaient donc celui qui ne fait qu'analyser sur un écran que sa garde
	 * refuse, et son parcours s'arrêtait à la première page.
	 */
	public function testTheSectionLeadsWhereTheRightAllows(): void {

		$eAnalyst = $this->connectAs(Role::DENIED, accountingAnalyze: TRUE);

		$this->assertTrue(str_contains($eAnalyst->getAccountingUrl(), '/etats-financiers/'), 'analyse seule : la section mène à la synthèse');
		$this->assertTrue(str_contains($eAnalyst->getAccessUrl(), '/etats-financiers/'), 'et la page d\'accueil aussi');

		$eAccountant = $this->connectAs(Role::LIMITED);

		$this->assertFalse(str_contains($eAccountant->getAccountingUrl(), '/etats-financiers/'), 'accès comptable : la section garde sa destination');

	}

	/**
	 * Les archives se lisent, elles ne se créent pas.
	 *
	 * L'écran s'ouvre au droit d'analyse parce qu'il porte des documents, et son bouton « Nouvelle
	 * archive » disparaît alors. Le module refusait déjà l'écriture, mais un bouton qui mène à un
	 * refus est un défaut d'écran : ce test tient les deux bouts, la porte ouverte et le geste fermé.
	 */
	public function testArchivesAreReadableButNotCreatable(): void {

		$eStructure = $this->connectAs(Role::DENIED, accountingAnalyze: TRUE);

		$this->assertTrue($eStructure->canAnalyzeAccounting(), 'la page des archives s\'ouvre');
		// Le bouton et le module posent la même question : ArchiveUi::getManageTitle() teste
		// canManageAccounting() sur la structure, et Archive::canWrite() la teste sur la structure
		// connectée. Une seule assertion couvre donc les deux, et ce socle n'installe pas de
		// structure connectée pour ne pas laisser d'état global derrière lui.
		$this->assertFalse($eStructure->canManageAccounting(), 'ni le bouton ni le module n\'acceptent la création');

	}

	/**
	 * Le comptable ordinaire porte le droit sans avoir le rôle dédié : le droit large contient
	 * l'étroit, comme canObserveAccounting() rend vrai pour un rôle FULL. C'est ce qui permet de ne
	 * poser qu'une question sur les écrans de synthèse au lieu d'y répéter un couple de droits.
	 */
	public function testAccountingRolesCarryTheRight(): void {

		$this->assertTrue($this->connectAs(Role::LIMITED)->canAnalyzeAccounting(), 'LIMITED consulte la synthèse');
		$this->assertTrue($this->connectAs(Role::FULL)->canAnalyzeAccounting(), 'FULL consulte la synthèse');

	}

	/**
	 * ⚠️ Member::isRole() rend vrai pour tout administrateur, quel que soit le droit demandé : un
	 * administrateur porte donc ce droit sans qu'on le lui ait donné. Ce n'est pas un défaut, c'est
	 * la règle du cadriciel, et le test la fixe pour que personne ne la découvre à ses dépens.
	 */
	public function testAdminCarriesTheRightWithoutHavingIt(): void {

		$eStructure = $this->connectAs(Role::DENIED, accountingAnalyze: FALSE, admin: TRUE);

		$this->assertTrue($eStructure->canAnalyzeAccounting(), 'un administrateur porte le droit');

	}

	/**
	 * La page des rôles dit ce que chaque rôle permet par `Role::grants()`, qui recopie la part « rôle »
	 * des droits de la structure : la comptabilité ouvre la synthèse et le dépôt de justificatifs sans
	 * leur case, et une carte qui lirait la case seule dirait fermé ce qui est ouvert. Chaque droit de
	 * la page doit donc rendre la réponse de la méthode qui le garde, pour chaque jeu de droits : le
	 * planning et la comptabilité à leurs trois niveaux, et les six cases toutes fermées, toutes
	 * ouvertes, puis une seule ouverte à la fois.
	 */
	public function testTheRolePageSaysWhatTheStructureAllows(): void {

		$checks = [
			'planning' => fn(Structure $eStructure) => $eStructure->canPlanningLimited(),
			'productionObserve' => fn(Structure $eStructure) => $eStructure->canObserveProduction(),
			'productionAnalyze' => fn(Structure $eStructure) => $eStructure->canAnalyzeProduction(),
			'selling' => fn(Structure $eStructure) => $eStructure->canSelling(),
			'commercialisationAnalyze' => fn(Structure $eStructure) => $eStructure->canAnalyzeCommercialisation(),
			'accounting' => fn(Structure $eStructure) => $eStructure->canObserveAccounting(),
			'accountingProof' => fn(Structure $eStructure) => $eStructure->canDepositProof(),
			'accountingAnalyze' => fn(Structure $eStructure) => $eStructure->canAnalyzeAccounting(),
		];

		$boxes = ['productionObserve', 'productionAnalyze', 'selling', 'commercialisationAnalyze', 'accountingProof', 'accountingAnalyze'];

		$boxSets = [
			array_fill_keys($boxes, FALSE),
			array_fill_keys($boxes, TRUE),
		];

		foreach($boxes as $box) {
			$boxSets[] = [$box => TRUE] + array_fill_keys($boxes, FALSE);
		}

		foreach([Role::DENIED, Role::LIMITED, Role::FULL] as $planning) {

			foreach([Role::DENIED, Role::LIMITED, Role::FULL] as $accounting) {

				foreach($boxSets as $boxSet) {

					$rights = ['planning' => $planning] + $boxSet;

					$eStructure = $this->connectAs($accounting, rights: $rights);
					$eRole = new Role(['admin' => FALSE, 'accounting' => $accounting] + $rights);

					$set = 'planning '.$planning.', comptabilité '.$accounting.', cases ouvertes '.implode(', ', array_keys(array_filter($boxSet)));

					foreach($checks as $property => $check) {
						$this->assertEquals($check($eStructure), $eRole->grants($property), $property.' ('.$set.')');
					}

				}

			}

		}

		// Un administrateur a tous les droits, toutes cases fermées.
		$eStructure = $this->connectAs(Role::DENIED, admin: TRUE);
		$eRole = new Role(['admin' => TRUE, 'accounting' => Role::DENIED, 'planning' => Role::DENIED] + array_fill_keys($boxes, FALSE));

		foreach($checks as $property => $check) {
			$this->assertTrue($eRole->grants($property), $property.' (administrateur)');
			$this->assertEquals($check($eStructure), $eRole->grants($property), $property.' (administrateur, contre la structure)');
		}

	}

}
?>
