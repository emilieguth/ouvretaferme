<?php
namespace structure;

/**
 * L'acceptation des CGV, une ligne par personne, par structure et par version (chantier marketplace, lot A, puis
 * chantier legal) : la case refusée sans être cochée, une seule ligne par personne et par version malgré un double
 * envoi, la dernière version acceptée, une version nouvelle qui ne retire rien, un membre puis l'administratrice de la
 * même structure, et une même personne dans deux structures.
 *
 * Décor : les structures F1 et F2, l'administratrice de F1 et un second membre de F1, lus dans le décor des tests ; l'acceptation est écrite dans la
 * transaction de la méthode, annulée ensuite. Aucun appel à Stripe.
 *
 * Lancement : dev/test package=structure file=Terms
 */
class TermsTest extends \dev\TransactionTest {

	private const EMAIL_ADMIN = 'decor.f1.admin@example.org';
	private const EMAIL_MEMBER = 'decor.f1.planning@example.org';

	private Structure $eStructure;
	private \user\User $eUser;
	private \user\User $eUserMember;

	private \user\User $eUserInitial;

	private array $terms;

	public function init(): void {

		$this->eStructure = StructureLib::getById(FixtureLib::F1);

		$this->eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_ADMIN)
			->get();

		$this->eUserMember = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_MEMBER)
			->get();

		$this->terms = StructureSetting::$terms;

	}

	protected function getTransactionModel(): \ModuleModel {
		return Terms::model();
	}

	public function setUp(): void {

		parent::setUp();

		StructureSetting::$terms = $this->terms;

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		if($this->eUser->notEmpty()) {
			\user\ConnectionLib::setOnline($this->eUser);
		}

		// Chaque cas part d'une F1 sans acceptation. Le produit ne retire jamais une acceptation, qui est une preuve :
		// aucun Lib ne le fait, l'effacement passe donc par le modèle, dans la transaction annulée au tearDown()
		Terms::model()
			->whereStructure($this->eStructure)
			->delete();

	}

	// L'utilisateur connecté est une propriété du processus, que le rollback n'annule pas : il suivrait les fichiers suivants
	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private function assertDecor(): bool {

		return (
			$this->assertDecorPresent($this->eStructure->notEmpty(), 'la structure F1 du décor') and
			$this->assertDecorPresent($this->eUser->notEmpty(), 'le compte '.self::EMAIL_ADMIN)
		);

	}

	private function countTerms(): int {

		return Terms::model()
			->whereStructure($this->eStructure)
			->count();

	}

	// Les archives se rangent par date de citation : deux versions à la même date s'y écraseraient
	public function testEachVersionHasItsDate(): void {

		$this->assertEquals(array_keys($this->terms), array_keys(StructureSetting::$termsDatedAt), 'chaque version a sa date de citation');
		$this->assertEquals(count(StructureSetting::$termsDatedAt), count(array_unique(StructureSetting::$termsDatedAt)), 'deux versions ne se citent pas à la même date');
		$this->assertEquals('document/v2/cgv.pdf', \main\MainSetting::getDocumentPath('cgv', $this->terms, 2), 'une version précédente sous son dossier');
		$this->assertEquals('document/cgv.pdf', \main\MainSetting::getDocumentPath('cgv', $this->terms, TermsLib::getLatestVersion()), 'la dernière sous cgv.pdf');

	}

	public function testRefusedWithoutCheckbox(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		try {
			TermsLib::acceptFromInput($this->eStructure, []);
			$this->assertFail('la case non cochée aurait dû être refusée');
		} catch(\FailAction) {
			$this->assertTrue($fw->has('Terms::terms.check'), 'le refus porte la clé Terms::terms.check : '.$fw);
		}

		$this->assertEquals(0, $this->countTerms(), 'rien n\'est enregistré');

		foreach([['terms' => '0'], ['terms' => ''], ['terms' => ['1']]] as $input) {

			try {
				TermsLib::acceptFromInput($this->eStructure, $input);
				$this->assertFail('une case postée à '.json_encode($input['terms']).' aurait dû être refusée');
			} catch(\FailAction) {
				$this->assertEquals(0, $this->countTerms(), 'une case postée à '.json_encode($input['terms']).' ne vaut pas accord');
			}

		}
		$this->assertFalse(TermsLib::hasAccepted($this->eStructure), 'la structure n\'a rien accepté');

	}

	public function testRefusedWhenLoggedAsSomeoneElse(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		// Une connexion « en tant que » se reconnaît à l'utilisateur d'origine gardé en session
		\session\SessionLib::set('userOld', $this->eUser['id']);

		$fw = new \FailWatch();

		try {
			TermsLib::acceptFromInput($this->eStructure, ['terms' => '1']);
			$this->assertFail('une case cochée sous une connexion « en tant que » aurait dû être refusée');
		} catch(\FailAction) {
			$this->assertTrue($fw->has('Terms::terms.external'), 'le refus porte la clé Terms::terms.external : '.$fw);
		} finally {
			\session\SessionLib::delete('userOld');
		}

		$this->assertEquals(0, $this->countTerms(), 'aucune acceptation n\'est prêtée à l\'administrateur');

	}

	public function testAcceptedOnceDespiteDoubleSubmit(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		TermsLib::acceptFromInput($this->eStructure, ['terms' => '1']);
		TermsLib::acceptFromInput($this->eStructure, ['terms' => '1']);

		$this->assertEquals(1, $this->countTerms(), 'un double envoi ne garde qu\'une acceptation');
		$this->assertTrue(TermsLib::hasAccepted($this->eStructure), 'la structure a accepté');

		$eTerms = TermsLib::getLast($this->eStructure);

		$this->assertEquals(TermsLib::getLatestVersion(), $eTerms['version'], 'la version acceptée est la dernière déclarée');
		$this->assertEquals($this->eUser['id'], $eTerms['user']['id'], 'l\'acceptation est au nom de qui a coché');
		$this->assertEquals('Alice', $eTerms['user']['firstName'], 'le nom de qui a coché se lit pour l\'écran');

	}

	public function testNewVersionKeepsAcceptance(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		TermsLib::accept($this->eStructure, $this->eUser);

		$versionAccepted = TermsLib::getLatestVersion();

		StructureSetting::$terms[$versionAccepted + 1] = '2027-06-01';

		$this->assertTrue(TermsLib::hasAccepted($this->eStructure), 'une version nouvelle ne retire pas l\'acceptation de la précédente (R-08)');
		$this->assertEquals($versionAccepted, TermsLib::getLast($this->eStructure)['version'], 'la version acceptée reste lisible');

		TermsLib::accept($this->eStructure, $this->eUser);

		$this->assertEquals(2, $this->countTerms(), 'la version nouvelle s\'accepte à côté de la précédente');
		$this->assertEquals($versionAccepted + 1, TermsLib::getLast($this->eStructure)['version'], 'la dernière acceptée se lit en premier');

	}

	public function testOtherStructureUntouched(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		TermsLib::accept($this->eStructure, $this->eUser);

		$this->assertFalse(TermsLib::hasAccepted(StructureLib::getById(FixtureLib::F2)), 'l\'acceptation n\'engage que sa structure');
		$this->assertTrue(TermsLib::getLast(StructureLib::getById(FixtureLib::F2))->empty(), 'une structure sans acceptation rend un élément vide');

	}

	// La ligne d'un membre n'ôte rien à celle de l'administratrice : chacun accepte pour lui-même
	public function testMemberThenAdmin(): void {

		if(
			$this->assertDecor() === FALSE or
			$this->assertDecorPresent($this->eUserMember->notEmpty(), 'le compte '.self::EMAIL_MEMBER) === FALSE
		) {
			return;
		}

		TermsLib::accept($this->eStructure, $this->eUserMember);

		$this->assertTrue(TermsLib::hasAcceptedLatest($this->eStructure, $this->eUserMember), 'le membre a accepté');
		$this->assertFalse(TermsLib::hasAcceptedLatest($this->eStructure, $this->eUser), 'l\'administratrice n\'a encore rien accepté');

		\user\ConnectionLib::setOnline($this->eUser);
		TermsLib::acceptFromInput($this->eStructure, ['terms' => '1']);

		$this->assertTrue(TermsLib::hasAcceptedLatest($this->eStructure, $this->eUser), 'la case cochée écrit la ligne de l\'administratrice');
		$this->assertEquals(2, $this->countTerms(), 'les deux lignes coexistent à la même version');
		$this->assertEquals($this->eUser['id'], TermsLib::getLast($this->eStructure)['user']['id'], 'la dernière acceptation est celle de l\'administratrice');

		TermsLib::accept($this->eStructure, $this->eUserMember);

		$this->assertEquals(2, $this->countTerms(), 'un second envoi du membre n\'ajoute rien');

	}

	public function testSamePersonInTwoStructures(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eStructureOther = StructureLib::getById(FixtureLib::F2);

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2 du décor') === FALSE) {
			return;
		}

		// F2 peut porter des acceptations venues de la copie de prod : seule compte celle de la personne du cas
		Terms::model()
			->whereStructure($eStructureOther)
			->whereUser($this->eUser)
			->delete();

		TermsLib::accept($this->eStructure, $this->eUser);

		$this->assertTrue(TermsLib::hasAcceptedLatest($this->eStructure, $this->eUser), 'acceptées pour F1');
		$this->assertFalse(TermsLib::hasAcceptedLatest($eStructureOther, $this->eUser), 'la même personne n\'a rien accepté pour F2');

		TermsLib::accept($eStructureOther, $this->eUser);

		$this->assertTrue(TermsLib::hasAcceptedLatest($eStructureOther, $this->eUser), 'puis acceptées pour F2, sur sa propre ligne');
		$this->assertEquals(1, $this->countTerms(), 'F1 garde sa seule ligne');

	}

}
?>
