<?php
namespace api;

require_once __DIR__.'/../vendor/autoload.php';

/**
 * C1 de la fiche sécurité du lot mcp L1 : un client enregistré seul (RFC 7591) choisit son nom, qui ne prouve rien.
 * L'écran de consentement le désigne par l'hôte de l'adresse de retour, le seul fait de la demande que league vérifie,
 * dans le titre et dans les phrases de ce qu'il pourra faire, et ne cite son nom qu'en le disant déclaré ; le choix
 * de la structure ne le nomme pas.
 *
 * Le rendu se lit ici, contre la règle des tests d'écran, parce qu'il porte un contrat que l'œil ne juge pas : qu'un
 * client nommé « Ouvretaferme » ne se fasse jamais passer pour un autre dans ce qu'il montre à l'administrateur.
 *
 * Lancement : dev/test package=api file=DynamicClientConsent
 */
class DynamicClientConsentTest extends \Test {

	const NAME = 'Ouvretaferme officiel';

	public function testDynamicClientIsNamedByHost(): void {

		$h = $this->render(TRUE, 'https://agent.example.org/api/mcp/auth_callback');

		$this->assertTrue(str_contains($h, '<b>agent.example.org</b>'), 'l\'hôte désigne l\'application');
		$this->assertEquals(1, substr_count($h, encode(self::NAME)), 'le nom déclaré ne paraît qu\'une fois');
		$this->assertTrue(str_contains($h, '« '.encode(self::NAME).' »'), 'dans la phrase qui le dit déclaré');
		$this->assertFalse(str_contains($h, '<b>'.encode(self::NAME).'</b>'), 'jamais en titre ni en sujet d\'une phrase');

	}

	public function testLoopbackIsNamedAsInstalled(): void {

		$h = $this->render(TRUE, 'http://127.0.0.1:3118/callback');

		$this->assertFalse(str_contains($h, '<b>127.0.0.1</b>'));
		$this->assertEquals(1, substr_count($h, encode(self::NAME)));

	}

	public function testDeclaredNameIsEscaped(): void {

		$h = $this->render(TRUE, 'https://agent.example.org/api/mcp/auth_callback', '<script>alert(1)</script>');

		$this->assertFalse(str_contains($h, '<script>alert(1)</script>'));

	}

	public function testTeamClientKeepsItsName(): void {

		$h = $this->render(FALSE, 'https://example.org/callback');

		$this->assertTrue(str_contains($h, '<b>'.encode(self::NAME).'</b>'), 'une application de l\'équipe garde son nom, que l\'équipe a relu');

	}

	/**
	 * Le choix de la structure, avant le consentement, ne nomme pas un client enregistré seul.
	 */
	public function testReferenceChoiceTitle(): void {

		$title = new AuthorizeUi()->getReferenceChoiceTitle($this->getClient(TRUE, 'https://agent.example.org/api/mcp/auth_callback', self::NAME));

		$this->assertFalse(str_contains($title, self::NAME), 'ni le nom déclaré');
		$this->assertFalse(str_contains($title, 'agent.example.org'), 'ni l\'hôte, qui peut tenir en un mot de 63 lettres par label');
		$this->assertTrue(str_contains(new AuthorizeUi()->getReferenceChoiceTitle($this->getClient(FALSE, 'https://example.org/callback', self::NAME)), self::NAME), 'une application de l\'équipe garde son nom');

	}

	private function getClient(bool $isDynamic, string $redirectUri, string $name): Client {

		return new Client([
			'clientId' => 'zzTest-consent',
			'name' => $name,
			'redirectUris' => [$redirectUri],
			'isConfidential' => FALSE,
			'isPersonal' => FALSE,
			'isOfficial' => FALSE,
			'isDynamic' => $isDynamic,
		]);

	}

	private function render(bool $isDynamic, string $redirectUri, string $name = self::NAME): string {

		$eClient = $this->getClient($isDynamic, $redirectUri, $name);

		$authorizationRequest = new \League\OAuth2\Server\RequestTypes\AuthorizationRequest();
		// Le client n'existe pas en base : son entité league se bâtit comme le dépôt la bâtit
		$authorizationRequest->setClient(new \ReflectionMethod(ClientRepositoryLib::class, 'toEntity')->invoke(new ClientRepositoryLib(), $eClient));
		$authorizationRequest->setRedirectUri($redirectUri);
		$authorizationRequest->setScopes([]);

		$redirectHost = parse_url($redirectUri, PHP_URL_HOST);

		return new AuthorizeUi()->consent($authorizationRequest, $eClient, $redirectHost, new ClientRequest(), 1, 'Structure du test', ['production.crops:read'], ['production.crops:read'], [], TRUE);

	}

}
?>
