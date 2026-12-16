<?php
namespace communication;

/**
 * La façade des salons de l'équipe : sans porteur l'envoi rend FALSE, le salon de sécurité ne part pas hors
 * production, un salon inconnu lève, et le porteur reçoit le message tel que l'appelant l'a écrit.
 *
 * Lancement : dev/test package=communication file=TeamChannel
 */
class TeamChannelTest extends \Test {

	private ?\Closure $senderInitial;

	public function setUp(): void {
		$this->senderInitial = TeamChannelLib::getSender();
	}

	public function tearDown(): void {
		TeamChannelLib::setSender($this->senderInitial);
	}

	public function testWithoutSenderNothingLeaves(): void {

		TeamChannelLib::setSender(NULL);

		$this->assertEquals(NULL, TeamChannelLib::getSender(), 'un porteur retiré n\'en laisse aucun');
		$this->assertFalse(TeamChannelLib::send('Message', [], TeamChannelLib::TEAM));

	}

	public function testSenderReceivesTheMessage(): void {

		$calls = [];

		TeamChannelLib::setSender(function(string $content, array $embeds, string $channel) use(&$calls): bool {
			$calls[] = [$content, $embeds, $channel];
			return TRUE;
		});

		$this->assertTrue(TeamChannelLib::send('Message', [['title' => 'Titre']], TeamChannelLib::LAW));
		$this->assertTrue(TeamChannelLib::send('Défaut'));

		$this->assertEquals([
			['Message', [['title' => 'Titre']], TeamChannelLib::LAW],
			['Défaut', [], TeamChannelLib::TEAM],
		], $calls);

		TeamChannelLib::setSender(fn(string $content, array $embeds, string $channel): bool => FALSE);

		$this->assertFalse(TeamChannelLib::send('Refusé'), 'le refus du porteur remonte à l\'appelant');

	}

	public function testSecurityChannelStaysInProduction(): void {

		$calls = 0;

		TeamChannelLib::setSender(function(string $content, array $embeds, string $channel) use(&$calls): bool {
			$calls++;
			return TRUE;
		});

		$this->assertFalse(TeamChannelLib::send('Connexion', [], TeamChannelLib::SECURITY));
		$this->assertEquals(0, $calls, 'hors production, le porteur n\'est pas appelé pour le salon de sécurité');

	}

	public function testUnknownChannelThrows(): void {

		TeamChannelLib::setSender(fn(string $content, array $embeds, string $channel): bool => TRUE);

		try {
			TeamChannelLib::send('Message', [], 'zz-salon');
			$this->assertTrue(FALSE, 'un salon inconnu doit lever');
		} catch(\Exception $exception) {
			$this->assertEquals('Unknown team channel \'zz-salon\'', $exception->getMessage());
		}

	}

}
?>
