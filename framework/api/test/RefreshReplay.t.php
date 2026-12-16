<?php
namespace api;

/**
 * league fait tourner le jeton de renouvellement à chaque échange et révoque le précédent. Quand ce précédent revient,
 * il a été copié : l'application légitime ou celui qui l'a pris tient déjà son successeur, et la connexion entière
 * tombe (RFC 9700, 4.14.2). Chaque jeton retient pour cela le premier de sa connexion (`AccessToken.origin`). Dans les
 * 30 secondes de la rotation, tant que la paire qui a succédé n'a pas tourné, le rejeu la rend à nouveau : c'est le
 * cas d'une application qui a perdu la réponse (`AccessToken.parent`).
 *
 * Lancement : dev/test package=api file=RefreshReplay
 */
class RefreshReplayTest extends OAuthTest {

	public function testRotationKeepsTheOriginOfTheConnection(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$connection = $this->connect($eClient, $this->eUser)['body'];
		$renewed = $this->refresh($eClient, $connection['refresh_token'])['body'];
		$renewedTwice = $this->refresh($eClient, $renewed['refresh_token'])['body'];

		$eAccessTokenFirst = $this->getAccessTokenByJwt($connection['access_token']);

		$this->assertTrue($eAccessTokenFirst['origin']->empty(), 'le premier jeton ouvre la connexion');
		$this->assertTrue($this->getAccessTokenByJwt($renewed['access_token'])['origin']->is($eAccessTokenFirst), 'le renouvellement désigne le premier jeton');
		$this->assertTrue($this->getAccessTokenByJwt($renewedTwice['access_token'])['origin']->is($eAccessTokenFirst), 'le suivant aussi, et non le jeton qu\'il remplace');

		$connectionOther = $this->connect($eClient, $this->eUser)['body'];

		$this->assertTrue($this->getAccessTokenByJwt($connectionOther['access_token'])['origin']->empty(), 'une connexion neuve n\'hérite pas de l\'origine du dernier renouvellement');

	}

	public function testReplayAfterRotationCutsTheConnection(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$this->setClock('2026-11-18 09:00:00');

		$connection = $this->connect($eClient, $this->eUser)['body'];
		$renewed = $this->refresh($eClient, $connection['refresh_token'])['body'];
		$connectionOther = $this->connect($eClient, $this->eUser)['body'];

		$this->setClock('2026-11-18 10:00:00');

		$this->assertEquals(
			[400, 'invalid_grant'],
			$this->getStatusAndError($this->refresh($eClient, $connection['refresh_token'])),
			'le renouvellement rejoué est refusé'
		);

		$eAccessTokenRenewed = $this->getAccessTokenByJwt($renewed['access_token']);

		$this->assertTrue($eAccessTokenRenewed['revoked'], 'le jeton né du renouvellement légitime tombe');
		$this->assertEquals('2026-11-18 10:00:00', $eAccessTokenRenewed['revokedAt'], 'à l\'heure du rejeu');
		$this->assertEquals('2026-11-18 09:00:00', $this->getAccessTokenByJwt($connection['access_token'])['revokedAt'], 'le jeton déjà tourné garde la date de sa révocation');

		$this->assertEquals(
			[400, 'invalid_grant'],
			$this->getStatusAndError($this->refresh($eClient, $renewed['refresh_token'])),
			'son renouvellement aussi : la connexion est coupée des deux côtés'
		);

		$this->assertFalse($this->getAccessTokenByJwt($connectionOther['access_token'])['revoked'], 'une autre connexion du même compte reste ouverte');
		$this->assertEquals(200, $this->refresh($eClient, $connectionOther['refresh_token'])['status'], 'et se renouvelle');

	}

	/**
	 * Le jeton copié est le plus souvent un jeton du milieu de la connexion : son rejeu coupe aussi ce qui est né
	 * avant lui et après lui, retrouvé par le premier jeton.
	 */
	public function testReplayInTheMiddleCutsTheWholeConnection(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$this->setClock('2026-11-18 09:00:00');

		$connection = $this->connect($eClient, $this->eUser)['body'];
		$renewed = $this->refresh($eClient, $connection['refresh_token'])['body'];
		$renewedTwice = $this->refresh($eClient, $renewed['refresh_token'])['body'];

		$this->setClock('2026-11-18 10:00:00');

		$this->assertEquals([400, 'invalid_grant'], $this->getStatusAndError($this->refresh($eClient, $renewed['refresh_token'])), 'le renouvellement du milieu rejoué est refusé');

		$this->assertTrue($this->getAccessTokenByJwt($renewedTwice['access_token'])['revoked'], 'le dernier jeton tombe');
		$this->assertEquals([400, 'invalid_grant'], $this->getStatusAndError($this->refresh($eClient, $renewedTwice['refresh_token'])), 'et son renouvellement aussi');

	}

	/**
	 * Le rejeu dans le délai rend la paire que la rotation a émise, sans en écrire une autre : l'application qui a perdu
	 * la réponse garde sa connexion, et un seul jeton reste vivant.
	 */
	public function testReplayWithinTheGraceGivesTheSamePair(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$this->setClock('2026-11-18 09:00:00');

		$connection = $this->connect($eClient, $this->eUser)['body'];
		$renewed = $this->refresh($eClient, $connection['refresh_token'])['body'];

		$eAccessTokenFirst = $this->getAccessTokenByJwt($connection['access_token']);
		$eAccessTokenRenewed = $this->getAccessTokenByJwt($renewed['access_token']);

		$this->assertTrue($eAccessTokenRenewed['parent']->is($eAccessTokenFirst), 'le jeton neuf désigne celui qu\'il remplace');

		$this->setClock('2026-11-18 09:00:20');

		$tokens = $this->countAccessTokens($eClient);
		$replayed = $this->refresh($eClient, $connection['refresh_token']);

		$this->assertEquals(200, $replayed['status'], 'le rejeu dans le délai est accepté');
		$this->assertTrue($this->getAccessTokenByJwt($replayed['body']['access_token'])->is($eAccessTokenRenewed), 'il rend le jeton d\'accès de la rotation');
		$this->assertEquals($tokens, $this->countAccessTokens($eClient), 'sans en écrire un autre');
		$this->assertFalse($this->getAccessTokenByJwt($renewed['access_token'])['revoked'], 'la connexion reste ouverte');
		$this->assertEquals('2026-11-18 09:00:00', $this->getAccessTokenByJwt($connection['access_token'])['revokedAt'], 'le délai court toujours depuis la rotation');

		$this->setClock('2026-11-18 09:00:30');

		$next = $this->refresh($eClient, $replayed['body']['refresh_token']);

		$this->assertEquals(200, $next['status'], 'le renouvellement rendu tourne');

		$this->setClock('2026-11-18 09:00:31');

		$this->assertTrue(
			$this->getAccessTokenByJwt($this->refresh($eClient, $renewed['refresh_token'])['body']['access_token'] ?? '')->is($this->getAccessTokenByJwt($next['body']['access_token'])),
			'il est celui de la rotation : le rejouer donne la paire qui lui a succédé'
		);

	}

	public function testReplayAfterTheGraceCutsTheConnection(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$this->setClock('2026-11-18 09:00:00');

		$connection = $this->connect($eClient, $this->eUser)['body'];
		$renewed = $this->refresh($eClient, $connection['refresh_token'])['body'];

		$this->setClock('2026-11-18 09:00:30');

		$this->assertEquals(200, $this->refresh($eClient, $connection['refresh_token'])['status'], 'à 30 secondes, le rejeu est encore accepté');

		$this->setClock('2026-11-18 09:00:31');

		$this->assertEquals([400, 'invalid_grant'], $this->getStatusAndError($this->refresh($eClient, $connection['refresh_token'])), 'à 31, il est refusé');
		$this->assertTrue($this->getAccessTokenByJwt($renewed['access_token'])['revoked'], 'et la connexion tombe');

	}

	public function testReplayAfterTheSuccessorTurnedCutsTheConnection(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$this->setClock('2026-11-18 09:00:00');

		$connection = $this->connect($eClient, $this->eUser)['body'];
		$renewed = $this->refresh($eClient, $connection['refresh_token'])['body'];

		$this->setClock('2026-11-18 09:00:05');

		$renewedTwice = $this->refresh($eClient, $renewed['refresh_token'])['body'];

		$this->setClock('2026-11-18 09:00:10');

		$this->assertEquals([400, 'invalid_grant'], $this->getStatusAndError($this->refresh($eClient, $connection['refresh_token'])), 'la paire qui a succédé a déjà tourné, le rejeu est refusé');
		$this->assertTrue($this->getAccessTokenByJwt($renewedTwice['access_token'])['revoked'], 'et la connexion tombe');

	}

	/**
	 * Une connexion coupée par la personne n'a plus de jeton vivant : son renouvellement rejoué ne réécrit rien.
	 */
	public function testReplayOfACutConnectionWritesNothing(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$this->setClock('2026-11-18 09:00:00');

		$connection = $this->connect($eClient, $this->eUser)['body'];

		AccessTokenLib::revokeChain($this->getAccessTokenByJwt($connection['access_token']));

		$this->setClock('2026-11-18 10:00:00');

		$this->assertEquals([400, 'invalid_grant'], $this->getStatusAndError($this->refresh($eClient, $connection['refresh_token'])), 'refusé');
		$this->assertEquals('2026-11-18 09:00:00', $this->getAccessTokenByJwt($connection['access_token'])['revokedAt'], 'la date de la coupure reste');

	}

	/**
	 * @return array{status: int, body: array, headers: array}
	 */
	private function refresh(Client $eClient, string $refreshToken): array {

		return $this->callToken([
			'grant_type' => 'refresh_token',
			'client_id' => $eClient['clientId'],
			'refresh_token' => $refreshToken,
		]);

	}

	private function countAccessTokens(Client $eClient): int {
		return AccessToken::model()->whereClient($eClient)->count();
	}

	private function getStatusAndError(array $response): array {
		return [$response['status'], $response['body']['error'] ?? NULL];
	}

}
?>
