<?php
namespace bank;

/**
 * Les annotations d'une opération bancaire (`bank\Annotation`).
 *
 * Trois contrats que l'écran ne peut pas rappeler :
 * - **les droits des rôles** : lire suppose de consulter la comptabilité, écrire de la tenir, modifier
 *   d'être l'auteur, supprimer d'être l'auteur ou l'administrateur ; aucune règle d'état (R3) ;
 * - **le texte** : vide, il est refusé par son propre message, au-delà de la borne du schéma par
 *   celui du schéma (CL-22, CL-23) ;
 * - **le sort des annotations avec l'opération** : une opération supprimée puis restaurée les garde
 *   (R11), un compte ou un import supprimés les emportent (CL-18) ;
 * - **les gestes de la ligne** (lot 3) : chacun ne paraît qu'à qui peut le faire, aucun pendant une
 *   écriture, et une ligne sans geste n'a pas de colonne pour eux.
 *
 * Les droits se posent en mémoire, par le cache des membres en ligne, comme
 * `structure/test/AccountingRights.t.php` : aucun rôle écrit, aucun cache Redis touché. Les
 * annotations et les opérations se posent dans la transaction de la méthode.
 *
 * Lancement : dev/test package=bank file=Annotation
 */
class AnnotationTest extends BankFixtureTest {

	/** Un identifiant d'utilisateur fictif par rôle, hors de ceux de la base. */
	const USER_AUTHOR = 910001;
	const USER_OTHER = 910002;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Les caches sont des propriétés de processus, que le rollback n'annule pas : un utilisateur fictif
	 * laissé connecté suivrait les méthodes et les fichiers suivants.
	 */
	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private static function getMemberCache(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');

	}

	private function connectAs(int $userId, string $accounting, bool $admin = FALSE): void {

		$eUser = new \user\User(['id' => $userId]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => $admin,
				'accounting' => $accounting,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [$userId => new \Collection([$this->eStructure['id'] => $eMember])] + ($property->getValue() ?? []));

	}

	/**
	 * Les quatre rôles devant une annotation écrite par `USER_AUTHOR`, et devant une annotation neuve.
	 */
	public function testRolesRights(): void {

		$eAnnotation = new Annotation([
			'createdBy' => new \user\User(['id' => self::USER_AUTHOR]),
		]);

		$cas = [
			// [utilisateur, accounting, admin, lire, créer, modifier, supprimer, qui]
			[self::USER_OTHER, \structure\Role::DENIED, FALSE, FALSE, FALSE, FALSE, FALSE, 'sans accès à la comptabilité'],
			[self::USER_OTHER, \structure\Role::LIMITED, FALSE, TRUE, FALSE, FALSE, FALSE, 'en accès limité'],
			[self::USER_OTHER, \structure\Role::FULL, FALSE, TRUE, TRUE, FALSE, FALSE, 'le comptable qui n\'en est pas l\'auteur'],
			[self::USER_AUTHOR, \structure\Role::FULL, FALSE, TRUE, TRUE, TRUE, TRUE, 'le comptable qui en est l\'auteur'],
			[self::USER_OTHER, \structure\Role::FULL, TRUE, TRUE, TRUE, FALSE, TRUE, 'l\'administrateur qui n\'en est pas l\'auteur'],
			// Un auteur repassé en accès limité ne touche plus à ce qu'il a écrit.
			[self::USER_AUTHOR, \structure\Role::LIMITED, FALSE, TRUE, FALSE, FALSE, FALSE, 'l\'auteur repassé en accès limité'],
		];

		foreach($cas as [$userId, $accounting, $admin, $read, $create, $update, $delete, $who]) {

			$this->connectAs($userId, $accounting, $admin);

			$this->assertEquals($read, $eAnnotation->canRead(), $who.' : lire');
			$this->assertEquals($create, new Annotation()->canCreate(), $who.' : annoter');
			$this->assertEquals($update, $eAnnotation->canUpdate(), $who.' : modifier');
			$this->assertEquals($delete, $eAnnotation->canDelete(), $who.' : supprimer');

		}

	}

	/**
	 * Le vide a son message, le trop long celui du schéma, et la borne elle-même passe. Les espaces
	 * seuls sont du vide : `build()` coupe la chaîne avant les étapes.
	 */
	public function testText(): void {

		$max = Annotation::model()->getPropertyRange('text')[1];

		$cas = [
			['', 'Annotation::text.empty'],
			['   ', 'Annotation::text.empty'],
			[str_repeat('é', $max + 1), 'Annotation::text.check'],
			[str_repeat('é', $max), NULL],
		];

		foreach($cas as [$text, $fail]) {

			$fw = new \FailWatch();

			$eAnnotation = new Annotation();
			$eAnnotation->build(['text'], ['text' => $text]);

			if($fail === NULL) {
				$this->assertTrue($fw->ok(), mb_strlen($text).' caractères sont acceptés');
			} else {
				$this->assertTrue($fw->has($fail), mb_strlen($text).' caractères sont refusés par '.$fail);
			}

		}

	}

	/**
	 * La ligne lit toutes ses annotations en une requête pour toute la page : deux annotations posées
	 * l'une après l'autre sur la même opération y sont toutes deux, de la plus ancienne à la plus
	 * récente, et l'opération voisine sans annotation reçoit une collection vide.
	 */
	public function testAttach(): void {

		$this->setAdminOnline();

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -25.34, 'Cotisation du décor');
		$eCashflowEmpty = $this->createBankCashflow(Cashflow::CREDIT, 12.5, 'Virement du décor');

		$eAnnotationFirst = $this->createAnnotation($eCashflow, 'Première');
		$eAnnotationSecond = $this->createAnnotation($eCashflow, 'Seconde');

		$cCashflow = new \Collection([$eCashflow['id'] => $eCashflow, $eCashflowEmpty['id'] => $eCashflowEmpty]);

		AnnotationLib::attach($cCashflow);

		$this->assertEquals(2, $eCashflow['nAnnotation'], 'les deux annotations comptent');
		$this->assertEquals([$eAnnotationFirst['id'], $eAnnotationSecond['id']], $eCashflow['cAnnotation']->getIds(), 'le fil va de la plus ancienne à la plus récente');
		$this->assertEquals('Seconde', $eCashflow['cAnnotation'][$eAnnotationSecond['id']]['text'], 'la seconde porte son texte');
		$this->assertTrue($eCashflow['cAnnotation'][$eAnnotationSecond['id']]['createdBy']->notEmpty(), 'la seconde porte son auteur');

		$this->assertEquals(0, $eCashflowEmpty['nAnnotation'], 'l\'opération voisine n\'en a aucune');
		$this->assertTrue($eCashflowEmpty['cAnnotation']->empty(), 'l\'opération voisine reçoit une collection vide');

		$cAnnotation = AnnotationLib::getByCashflow($eCashflow);
		$this->assertEquals([$eAnnotationFirst['id'], $eAnnotationSecond['id']], $cAnnotation->getIds(), 'le fil d\'une opération seule suit le même ordre');

	}

	/**
	 * Une modification pose sa date et se journalise avec le texte d'avant ; une création ne porte pas
	 * de date, un enregistrement sans changement de texte ne date ni ne journalise rien.
	 */
	public function testUpdatedAt(): void {

		$this->setAdminOnline();

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -8.0, 'Frais du décor');
		$eAnnotation = $this->createAnnotation($eCashflow, 'Avant');

		$this->assertEquals(NULL, AnnotationLib::getById($eAnnotation['id'])['updatedAt'], 'une annotation neuve n\'est pas modifiée');

		$logs = fn() => \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_CASHFLOW_ANNOTATION_UPDATE)->count();
		$logsBefore = $logs();

		AnnotationLib::update($eAnnotation, ['text']);

		$this->assertEquals(NULL, AnnotationLib::getById($eAnnotation['id'])['updatedAt'], 'un enregistrement du même texte ne date rien');
		$this->assertEquals($logsBefore, $logs(), 'un enregistrement du même texte ne journalise rien');

		$eAnnotation['text'] = 'Après';
		AnnotationLib::update($eAnnotation, ['text']);

		$this->assertEquals($logsBefore + 1, $logs(), 'la modification est journalisée');

		$eLog = \securing\Log::model()
			->select('data')
			->whereEvent(\securing\LogSetting::EVENT_CASHFLOW_ANNOTATION_UPDATE)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals('Avant', $eLog['data']['text'], 'le journal garde le texte d\'avant');

		$eAnnotationRead = AnnotationLib::getById($eAnnotation['id']);

		$this->assertEquals('Après', $eAnnotationRead['text'], 'le texte est écrit');
		$this->assertTrue($eAnnotationRead['updatedAt'] !== NULL, 'la modification est datée');

	}

	/**
	 * R11 : une opération supprimée garde ses annotations, et les retrouve restaurée.
	 */
	public function testDeletedCashflowKeepsAnnotations(): void {

		$this->setAdminOnline();

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -40.0, 'Prélèvement du décor');
		$this->createAnnotation($eCashflow, 'À garder');

		CashflowLib::deleteCasfhlow($eCashflow);

		$this->assertEquals(Cashflow::DELETED, CashflowLib::getById($eCashflow['id'])['status'], 'l\'opération est supprimée');
		$this->assertEquals(1, AnnotationLib::getByCashflow($eCashflow)->count(), 'supprimée, elle garde son annotation');

		$eCashflow['status'] = Cashflow::WAITING;
		CashflowLib::update($eCashflow, ['status']);

		$this->assertEquals(1, AnnotationLib::getByCashflow($eCashflow)->count(), 'restaurée, elle la retrouve');

	}

	/**
	 * CL-18 : supprimer un import ou un compte supprime physiquement leurs opérations, et leurs
	 * annotations avec elles, sans toucher à celles d'un autre compte.
	 */
	public function testImportAndAccountDeletionTakeAnnotations(): void {

		$this->setAdminOnline();

		$eCashflowKept = $this->createBankCashflow(Cashflow::CREDIT, 5.0, 'Virement gardé');
		$eAnnotationKept = $this->createAnnotation($eCashflowKept, 'Sur le compte du décor');

		// Un import sur le compte du décor, dont l'opération porte une annotation.
		$eImport = $this->getImport();
		$eCashflowImported = $this->createBankCashflow(Cashflow::DEBIT, -3.0, 'Opération importée');
		$eCashflowImported['import'] = $eImport;
		Cashflow::model()->select('import')->update($eCashflowImported);
		$eAnnotationImported = $this->createAnnotation($eCashflowImported, 'Sur l\'import');

		ImportLib::delete(ImportLib::getById($eImport['id']));

		$this->assertTrue(AnnotationLib::getById($eAnnotationImported['id'])->empty(), 'l\'import supprimé emporte l\'annotation de son opération');
		$this->assertTrue(AnnotationLib::getById($eAnnotationKept['id'])->notEmpty(), 'l\'annotation hors de l\'import reste');

		// Un second compte, supprimé avec son opération annotée.
		$eBankAccountOther = self::createBankAccount();
		$eCashflowOther = $this->createCashflow(Cashflow::DEBIT, -7.0, 'Opération de l\'autre compte');
		$eCashflowOther['account'] = $eBankAccountOther;
		Cashflow::model()->select('account')->update($eCashflowOther);
		$eAnnotationOther = $this->createAnnotation($eCashflowOther, 'Sur l\'autre compte');

		BankAccountLib::delete(BankAccountLib::getById($eBankAccountOther['id']));

		$this->assertTrue(AnnotationLib::getById($eAnnotationOther['id'])->empty(), 'le compte supprimé emporte l\'annotation de son opération');
		$this->assertTrue(AnnotationLib::getById($eAnnotationKept['id'])->notEmpty(), 'l\'annotation de l\'autre compte reste');

	}

	/**
	 * Les gestes que rend la ligne, sur une annotation écrite par un administrateur réel du décor : un
	 * auteur fictif n'a ni nom ni vignette à afficher. Les rôles se posent ensuite en mémoire, l'auteur
	 * gardant son identifiant.
	 */
	public function testRowGestures(): void {

		$this->setAdminOnline();
		$authorId = \user\ConnectionLib::getOnline()['id'];

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -12.0, 'Achat du décor');
		$eAnnotation = $this->createAnnotation($eCashflow, 'Écrite par l\'administrateur');

		$render = function(bool $editable, bool $open = FALSE, Annotation $eAnnotationEditing = new Annotation(), Annotation $eAnnotationNew = new Annotation()) use($eCashflow): string {
			AnnotationLib::attach(new \Collection([$eCashflow]));
			return new AnnotationUi()->getRow($eCashflow, $editable, $open, $eAnnotationEditing, $eAnnotationNew);
		};

		$cas = [
			// [utilisateur, accounting, admin, crayon, corbeille, qui]
			[$authorId, \structure\Role::FULL, FALSE, TRUE, TRUE, 'l\'auteur'],
			[self::USER_OTHER, \structure\Role::FULL, TRUE, FALSE, TRUE, 'l\'administrateur qui n\'en est pas l\'auteur'],
			[self::USER_OTHER, \structure\Role::FULL, FALSE, FALSE, FALSE, 'le comptable qui n\'en est pas l\'auteur'],
		];

		foreach($cas as [$userId, $accounting, $admin, $update, $delete, $who]) {

			$this->connectAs($userId, $accounting, $admin);

			$row = $render(TRUE);

			$this->assertTrue(str_contains($row, 'util-comment-hover'), $who.' : la ligne réserve la colonne des gestes');
			$this->assertEquals($update, str_contains($row, 'annotation:update'), $who.' : crayon');
			$this->assertEquals($delete, str_contains($row, 'annotation:doDelete'), $who.' : corbeille');

		}

		$this->connectAs($authorId, \structure\Role::FULL);

		$row = $render(TRUE, eAnnotationEditing: AnnotationLib::getById($eAnnotation['id']));
		$this->assertTrue(str_contains($row, 'annotation:doUpdate'), 'le crayon ouvre le champ de modification');
		$this->assertFalse(str_contains($row, 'annotation:doDelete'), 'aucun geste pendant une modification');

		// « Annuler » rend la ligne dans l'état qu'elle avait avant « Annoter » (décision du 2026-09-27).
		$cancelUrl = function(string $row): string {
			preg_match('/<a data-ajax="([^"]+)"[^>]*bank-annotation-cancel/', $row, $matches);
			return $matches[1] ?? '';
		};

		foreach([FALSE => 'fermée', TRUE => 'ouverte'] as $open => $state) {

			$eAnnotationNew = new Annotation(['cashflow' => $eCashflow, 'createdBy' => \user\UserLib::getById($authorId, \user\User::getSelection()), 'open' => (bool)$open]);
			AnnotationLib::attachRole(new \Collection([$eAnnotationNew]));

			$row = $render(TRUE, eAnnotationNew: $eAnnotationNew);
			$this->assertTrue(str_contains($row, 'annotation:doCreate'), '« Annoter » ouvre le champ d\'ajout');
			$this->assertFalse(str_contains($row, 'annotation:update'), 'aucun geste pendant un ajout');
			$this->assertTrue(str_contains($cancelUrl($row), 'annotation:row'), 'l\'ajout a son « Annuler »');
			$this->assertEquals((bool)$open, str_contains($cancelUrl($row), 'open=1'), '« Annuler » rend la ligne '.$state);

		}

		// L'entrée « Annoter » porte l'état ouvert de la ligne, que son « Annuler » rendra.
		$this->assertFalse(str_contains(new AnnotationUi()->getAction($eCashflow), 'open=1'), '« Annoter » sur une ligne fermée');
		$this->assertTrue(str_contains(new AnnotationUi()->getAction($eCashflow, TRUE), 'open=1'), '« Annoter » sur une ligne ouverte');

		foreach([FALSE => 'fermée', TRUE => 'ouverte'] as $open => $state) {

			$row = $render(TRUE, (bool)$open);
			$this->assertEquals((bool)$open, str_contains($row, 'bank-annotation-row-open'), 'ligne '.$state.' : la classe suit l\'état ouvert');

		}

		// L'accès limité, comme une désignation de règlement en cours, lit sans geste ni colonne pour eux.
		$this->connectAs($authorId, \structure\Role::LIMITED);

		$row = $render(FALSE);
		$this->assertFalse(str_contains($row, 'util-comment-hover'), 'sans geste, pas de colonne des gestes');
		$this->assertFalse(str_contains($row, 'annotation:update'), 'sans geste, pas de crayon');
		$this->assertFalse(str_contains($row, 'annotation:doDelete'), 'sans geste, pas de corbeille');

		$this->assertTrue(str_contains(new AnnotationUi()->getMarker($eCashflow, FALSE), 'readonly=1'), 'le repère d\'une ligne sans geste la garde sans geste');
		$this->assertFalse(str_contains(new AnnotationUi()->getMarker($eCashflow, TRUE), 'readonly=1'), 'le repère d\'une ligne à gestes les garde');

	}

	private function createAnnotation(Cashflow $eCashflow, string $text): Annotation {

		$eAnnotation = new Annotation([
			'cashflow' => $eCashflow,
			'text' => $text,
		]);

		AnnotationLib::create($eAnnotation);

		return $eAnnotation;

	}

}
?>
