<?php
namespace amap;

/**
 * Le décor part d'une AMAP sans invitation à chaque méthode, y compris quand une passe antérieure en
 * a laissé une hors de toute transaction, comme le fait un processus tué avant `tearDown()`.
 *
 * La méthode appelle elle-même `clearInvites()`, que `setUp()` appelle avant chaque méthode du
 * paquet, et juge ce qu'il rend : laissée au `setUp()` suivant, l'invitation sortirait en
 * avertissement à chaque passe, et un avertissement du paquet ne voudrait plus dire qu'une
 * invitation trainait.
 */
class FixtureInviteSweepTest extends AmapFixtureTest {

	/** L'invitation que la méthode écrit pour de bon, vide tant qu'elle n'a pas tourné */
	private \structure\Invite $eInviteLeft;

	public function init(): void {

		parent::init();

		$this->eInviteLeft = new \structure\Invite();

	}

	/** Ce que le balai n'aurait pas retiré, quand il est en défaut : la seule invitation que ce fichier a posée. */
	public function finalize(): void {

		if($this->eInviteLeft->notEmpty()) {

			$cInvite = $this->getInvites();

			if($cInvite->offsetExists($this->eInviteLeft['id'])) {
				\structure\InviteLib::delete($cInvite[$this->eInviteLeft['id']]);
			}

		}

		parent::finalize();

	}

	public function testClearInvitesSweepsWhatAPreviousRunLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertEquals([], $this->getInvites()->getIds(), 'témoin : la méthode part d\'une AMAP sans invitation');

		$this->leaveTransaction();

		$this->seedInviteLink($this->getStructure($this->amap), 'admin');

		$cInvite = $this->getInvites();

		if($this->assertDecorPresent($cInvite->count() === 1, 'une invitation écrite pour de bon sur l\'AMAP du décor') === FALSE) {
			return;
		}

		$this->eInviteLeft = $cInvite->first();

		$swept = $this->clearInvites();

		$this->assertEquals(
			[
				$this->eInviteLeft['id'] => [
					'id' => $this->eInviteLeft['id'],
					'type' => \structure\Invite::MEMBER,
					'status' => \structure\Invite::PENDING,
					'used' => 0,
					'createdAt' => $this->eInviteLeft['createdAt']
				]
			],
			$swept,
			'le balai rend, par son id, l\'invitation qu\'il retire, réduite à ce qui la nomme : ni adresse ni clé'
		);
		$this->assertEquals([], $this->getInvites()->getIds(), 'l\'AMAP du décor ne porte plus aucune invitation');

	}

	private function getInvites(): \Collection {

		return \structure\Invite::model()
			->select(\structure\Invite::getSelection())
			->whereStructure($this->amap)
			->getCollection(index: 'id');

	}

}
?>
