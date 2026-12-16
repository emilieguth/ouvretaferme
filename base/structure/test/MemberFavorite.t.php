<?php
namespace structure;

/**
 * La première structure de producteur d'un compte est favorite d'office sur son accueil, et elle seule.
 *
 * `MemberLib::create()` pose `favorite` : vrai pour la première adhésion du compte à une structure qui
 * accepte le favori, faux pour les suivantes, pour une boutique, une AMAP, un groupe, et pour une
 * adhésion qui naît hors du collectif.
 *
 * Décor : les structures de `FixtureLib`, et un compte fictif créé dans la transaction, qui n'a donc
 * aucune adhésion avant le test.
 *
 * Lancement : dev/test package=structure file=MemberFavorite
 */
class MemberFavoriteTest extends \dev\TransactionTest {

	/** Un domaine réservé, où rien n'est jamais délivré. */
	const EMAIL = 'zztest.favori@example.org';

	private \user\User $eUser;

	protected function getTransactionModel(): \ModuleModel {
		return Member::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Favori',
			'email' => self::EMAIL,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Sans `build()`, qui vérifierait ce qu'un formulaire d'inscription poste : aucun ne le poste ici, le
		// test fabrique un compte fictif dont il veut exactement les valeurs.
		\user\UserLib::create($this->eUser);

	}

	/** Une adhésion créée comme le produit la crée, et son favori relu en base. */
	private function join(int $structure, string $status = Member::IN): bool {

		$eMember = new Member([
			'user' => $this->eUser,
			'structure' => new Structure(['id' => $structure]),
			'role' => new Role(),
			'status' => $status
		]);

		MemberLib::create($eMember);

		return Member::model()
			->select(['favorite'])
			->whereId($eMember['id'])
			->get()['favorite'];

	}

	public function testFirstProducerIsFavorite(): void {

		$this->assertTrue($this->join(FixtureLib::F1), 'la première structure de producteur du compte');
		$this->assertFalse($this->join(FixtureLib::F2), 'la seconde attend le geste du compte');

	}

	/** Une AMAP ou un groupe peut être favori, mais seulement par le geste du compte. */
	public function testOtherTypesAreNeverFavoriteByDefault(): void {

		$this->assertFalse($this->join(FixtureLib::B1), 'une boutique');
		$this->assertFalse($this->join(FixtureLib::A1), 'une AMAP');
		$this->assertFalse($this->join(FixtureLib::G3), 'un réseau');
		$this->assertFalse($this->join(FixtureLib::G2), 'un groupe de formation');

		$this->assertTrue($this->join(FixtureLib::F1), 'et la première structure de producteur qui suit l\'est encore');

	}

	public function testOutMembershipDoesNotCount(): void {

		$this->assertFalse($this->join(FixtureLib::F1, Member::OUT), 'une adhésion hors du collectif n\'est pas favorite');
		$this->assertTrue($this->join(FixtureLib::F2), 'et ne prend pas la place de la première structure du compte');

	}

	public function testClosedStructureDoesNotCount(): void {

		$this->assertFalse($this->join(FixtureLib::F10), 'une adhésion à une structure fermée n\'est pas favorite');
		$this->assertTrue($this->join(FixtureLib::F1), 'et ne prend pas la place de la première structure ouverte du compte');

	}

	public function testWhatAcceptsFavorite(): void {

		$expected = [
			FixtureLib::F1 => TRUE,
			FixtureLib::B1 => FALSE,
			FixtureLib::A1 => TRUE,
			FixtureLib::G3 => TRUE,
		];

		foreach($expected as $id => $accept) {
			$this->assertEquals($accept, StructureLib::getById($id, ['id', 'type'])->acceptFavorite(), 'structure '.$id);
		}

	}

}
?>
