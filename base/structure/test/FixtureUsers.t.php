<?php
namespace structure;

/**
 * Les comptes du décor restent au décor : aucune adhésion à une structure qu'il ne sème pas, aucune
 * colonne de vue ou de visite écartée de son défaut (`FixtureLib::checkUsers()`).
 *
 * Un rouge ici dit que le décor a dérivé, pas que le lot en cours est faux : un script de recette ou
 * un écran a emprunté un compte `decor.%`, et les tests qui comptent ses adhésions ou ses vues
 * rougiront à leur tour sans rapport visible. Le message nomme le compte, la structure et la ligne,
 * de quoi retrouver qui les a posées.
 *
 * Lancement : dev/test package=structure file=FixtureUsers
 */
class FixtureUsersTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Member::model();
	}

	public function testAccountsStayInTheDecor(): void {

		$this->assertEquals([], FixtureLib::checkUsers(), 'les comptes du décor ont dérivé hors de FixtureLib::DECOR : retirer l\'adhésion ou remettre la colonne au défaut, et donner un compte à soi au script qui l\'a posée (FixtureLib::assertRecetteUser())');

	}

	public function testCheckNamesAMovedView(): void {

		$eMember = Member::model()
			->select('id')
			->join(\user\User::model(), 'm1.user = m2.id')
			->where('m2.email', FixtureLib::AUTHOR)
			->where('m1.structure', FixtureLib::F1)
			->get();

		$this->assertTrue($eMember->notEmpty(), 'le compte '.FixtureLib::AUTHOR.' est membre de F1');

		// Le témoin pose une vue que l'écran du planning écrirait : MemberLib n'a pas de chemin qui
		// la change hors d'une requête, et build() n'a rien à refuser sur cette valeur.
		Member::model()->update($eMember, ['viewPlanningHideDone' => TRUE]);

		$gaps = FixtureLib::checkUsers();

		// La ligne de l'adhésion nomme aussi les autres colonnes écartées sur la base où le test tourne
		$prefix = 'le compte '.FixtureLib::AUTHOR.' porte sur la structure '.FixtureLib::F1.' (structureMember '.$eMember['id'].') ';
		$gapsMember = array_filter($gaps, fn(string $gap) => str_starts_with($gap, $prefix));

		$this->assertTrue(
			count($gapsMember) === 1 and in_array('viewPlanningHideDone', explode(', ', substr(array_first($gapsMember), strlen($prefix), -strlen(' hors de leur défaut'))), TRUE),
			'la vue changée est nommée : '.implode(' · ', $gaps)
		);

	}

	public function testNewMembershipStaysAtDefault(): void {

		$eUser = \user\UserLib::getByEmail('decor.sans.structure@example.org');
		$eMemberAuthor = Member::model()
			->select('role')
			->join(\user\User::model(), 'm1.user = m2.id')
			->where('m2.email', FixtureLib::AUTHOR)
			->where('m1.structure', FixtureLib::F1)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty() and $eMemberAuthor->notEmpty(), 'le compte decor.sans.structure@example.org et le rôle de '.FixtureLib::AUTHOR.' sur F1') === FALSE) {
			return;
		}

		$eMember = new Member([
			'user' => $eUser,
			'structure' => new Structure(['id' => FixtureLib::F1]),
			'role' => $eMemberAuthor['role'],
			'status' => Member::IN,
		]);

		MemberLib::create($eMember);

		$gaps = array_filter(FixtureLib::checkUsers(), fn(string $gap) => str_contains($gap, '(structureMember '.$eMember['id'].')'));

		$this->assertEquals([], array_values($gaps), 'une adhésion que MemberLib::create() vient de poser reste au défaut');

	}

}
?>
