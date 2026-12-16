<?php
namespace dev;

/**
 * Le journal des erreurs n'enregistre aucune valeur qui authentifie son porteur.
 *
 * Chaque erreur enregistrait tout `$_COOKIE`, gardé trente jours (`DevSetting::ERROR_KEEP`), lu en
 * clair dans l'écran d'administration et emporté par chaque sauvegarde de la base commune, identifiants
 * de session et cookies `autologin` compris : une valeur recopiée de ce journal reconnectait son porteur
 * tant qu'elle n'avait pas expiré. La clé de reconnexion automatique, alors stockée en clair dans
 * `userUserAuto`, y est hachée depuis (`ChallengeLib::hashToken()`).
 *
 * Le masquage précédent ne visait que `password` et ne remplaçait que dix caractères
 * (`preg_replace([…], '*', $value, 10)`) : un mot de passe plus long laissait sa fin lisible.
 *
 * Lancement : dev/test package=dev file=ErrorSecret
 */
class ErrorSecretTest extends \Test {

	public function testACookieNeverKeepsItsValue(): void {

		$this->assertEquals(ErrorPhpLib::HIDDEN_VALUE, ErrorPhpLib::hideSecret('cookie', 'autologin', 'cle.12'), 'le jeton de reconnexion automatique est masqué');
		$this->assertEquals(ErrorPhpLib::HIDDEN_VALUE, ErrorPhpLib::hideSecret('cookie', 'sessionprod', '0123456789abcdef'), 'l\'identifiant de session est masqué');
		$this->assertEquals(ErrorPhpLib::HIDDEN_VALUE, ErrorPhpLib::hideSecret('cookie', 'euConsent', 'true'), 'un cookie anodin l\'est aussi, aucune liste de noms n\'ayant à être tenue à jour');

	}

	public function testASecretNameIsHiddenWhateverItsCase(): void {

		foreach(['password', 'oldPassword', 'apiKey', 'remoteKey', 'TOKEN', 'client_secret', 'hash', 'signature', 'x-session-tab'] as $name) {
			$this->assertEquals(ErrorPhpLib::HIDDEN_VALUE, ErrorPhpLib::hideSecret('post', $name, 'valeur'), $name.' est masqué en POST');
		}

		$this->assertEquals(ErrorPhpLib::HIDDEN_VALUE, ErrorPhpLib::hideSecret('get', 'key', 'toto'), 'la clé d\'un appel distant est masquée en GET');

	}

	public function testAnOrdinaryParameterIsKept(): void {

		$this->assertEquals('322', ErrorPhpLib::hideSecret('get', 'id', '322'), 'un identifiant reste lisible');
		$this->assertEquals(['12', '13'], ErrorPhpLib::hideSecret('post', 'ids', ['12', '13']), 'une valeur composée traverse telle quelle');

	}

	/**
	 * Un message cite l'URL qui a échoué, signature comprise.
	 *
	 * Erreur de production du 2026-10-02 sur `selling/invoice:doCreate` : pdf.js rendait
	 * `net::ERR_CERT_VERIFIER_CHANGED at https://www.ouvretaferme.org/selling/pdf:getInvoice?id=…&remoteKey=…`,
	 * et le journal gardait la signature en clair alors qu'il masquait le même argument en GET.
	 */
	public function testAUrlInAMessageKeepsNoSecret(): void {

		$this->assertEquals(
			'Error: net::ERR_CERT_VERIFIER_CHANGED at https://www.ouvretaferme.org/selling/pdf:getInvoice?id=42&remoteKey='.ErrorPhpLib::HIDDEN_VALUE,
			ErrorPhpLib::hideSecretInUrls('Error: net::ERR_CERT_VERIFIER_CHANGED at https://www.ouvretaferme.org/selling/pdf:getInvoice?id=42&remoteKey=1791993600-c0ffee'),
			'la signature est masquée, l\'identifiant reste lisible'
		);

		$this->assertEquals(
			'/api/x?token='.ErrorPhpLib::HIDDEN_VALUE.'&page=2 puis /y?apiKey='.ErrorPhpLib::HIDDEN_VALUE,
			ErrorPhpLib::hideSecretInUrls('/api/x?token=abc&page=2 puis /y?apiKey=def'),
			'chaque argument secret est masqué, en tête comme en suite de chaîne, et dans chaque URL du texte'
		);

		$this->assertEquals('Property nature of Element selling\Item is not set', ErrorPhpLib::hideSecretInUrls('Property nature of Element selling\Item is not set'), 'un message sans URL traverse tel quel');

	}

	/**
	 * Le masquage des URL est branché sur la construction de l'erreur, pour le message comme pour la requête.
	 */
	public function testTheBuiltErrorCarriesNoSecretInItsUrls(): void {

		$eError = new Error(['message' => 'PDF not generated at https://www.ouvretaferme.org/selling/pdf:getInvoice?id=42&remoteKey=1791993600-c0ffee']);

		new \ReflectionMethod(ErrorPhpLib::class, 'buildMore')->invoke(NULL, $eError);

		$this->assertFalse(str_contains($eError['message'], 'c0ffee'), 'la signature n\'apparaît plus dans le message enregistré');
		$this->assertTrue(str_contains($eError['message'], 'id=42'), 'l\'identifiant y reste');

	}

	/**
	 * Une requête refusée laisse au journal la forme de la requête et le nom de ce qui a échoué,
	 * jamais une valeur écrite : `Database::handleFailure()` met la requête entière dans le message
	 * de l'exception, mot de passe chiffré, jeton ou adresse compris, et MySQL y cite déjà la valeur
	 * qu'il refuse, sans en échapper les apostrophes.
	 */
	public function testASqlErrorKeepsNoValue(): void {

		$cases = [
			"1062 Duplicate entry 'MonJeton2026' for key 'user.email' - Full SQL query: INSERT INTO `user`(`email`, `id`) VALUES('MonJeton2026', 42)"
				=> "1062 Duplicate entry '(hidden)' for key 'user.email' - Full SQL query: INSERT INTO `user`(`email`, `id`) VALUES('(hidden)', 42)",
			"1062 Duplicate entry 'O'Brien' for key 'customer.name' - Full SQL query: INSERT INTO c VALUES('O\\'Brien')"
				=> "1062 Duplicate entry '(hidden)' for key 'customer.name' - Full SQL query: INSERT INTO c VALUES('(hidden)')",
			"1054 Unknown column 'tokenx' in 'field list' - Full SQL query: SELECT tokenx FROM t WHERE token = 'MonJeton2026'"
				=> "1054 Unknown column 'tokenx' in 'field list' - Full SQL query: SELECT tokenx FROM t WHERE token = '(hidden)'",
			"1064 You have an error in your SQL syntax near 'password = 'MonMotDePasse2026'' at line 1 - Full SQL query: SELECT 1 WHERE password = 'MonMotDePasse2026'"
				=> "1064 You have an error in your SQL syntax near '(hidden)' at line 1 - Full SQL query: SELECT 1 WHERE password = '(hidden)'",
			"1366 Incorrect string value: 'MonJeton2026' for column 'name' at row 1"
				=> "1366 Incorrect string value: '(hidden)' for column 'name' at row 1",
			"1146 Table 'dev_ouvretaferme.x' doesn't exist"
				=> "1146 Table 'dev_ouvretaferme.x' doesn't exist",
		];

		foreach($cases as $message => $expected) {
			$this->assertEquals($expected, ErrorPhpLib::hideSqlValues($message), 'valeurs remplacées, noms et nombres gardés : '.$expected);
		}

	}

	/**
	 * Le masquage est branché sur l'erreur d'une requête, et sur elle seule : le message d'une autre
	 * exception peut citer entre apostrophes ce qui sert à la lire, un nom de classe ou de fichier.
	 */
	public function testTheBuiltErrorOfAQueryCarriesNoValue(): void {

		$message = "1062 Duplicate entry 'MonJeton2026' for key 'user.email' - Full SQL query: UPDATE `user` SET `email` = 'MonJeton2026' WHERE `id` = 42";

		$eError = new Error(['message' => $message, 'class' => \QueryDatabaseException::class]);
		new \ReflectionMethod(ErrorPhpLib::class, 'buildMore')->invoke(NULL, $eError);

		$this->assertFalse(str_contains($eError['message'], 'MonJeton2026'), 'la valeur n\'apparaît plus dans le message enregistré');
		$this->assertTrue(str_contains($eError['message'], "for key 'user.email'"), 'l\'index refusé y reste');
		$this->assertTrue(str_contains($eError['message'], '`id` = 42'), 'la ligne visée y reste');

		$eError = new Error(['message' => "Class 'shop\\Foo' not found", 'class' => \Error::class]);
		new \ReflectionMethod(ErrorPhpLib::class, 'buildMore')->invoke(NULL, $eError);

		$this->assertEquals("Class 'shop\\Foo' not found", $eError['message'], 'une autre exception garde son message');

	}

	/**
	 * Un nom déclaré par une page est caché comme un nom de secret, par `hideSecret()` elle-même,
	 * que le journal des actions d'administration appelle aussi, et pour la seule requête : la liste
	 * survit au processus, qui en joue plusieurs en ligne de commande.
	 */
	public function testAHiddenParameterIsHiddenOnlyOnceDeclared(): void {

		$url = 'https://hooks.exemple.fr/a';

		$this->assertEquals($url, ErrorPhpLib::hideSecret('post', 'url', $url), 'url n\'est pas un nom de secret');

		ErrorPhpLib::hideParameter('url');

		try {
			$this->assertEquals(ErrorPhpLib::HIDDEN_VALUE, ErrorPhpLib::hideSecret('post', 'url', $url), 'le nom déclaré est caché');
			$this->assertEquals($url, ErrorPhpLib::hideSecret('post', 'urlBack', $url), 'un autre nom reste en clair');
		} finally {
			ErrorPhpLib::resetHiddenParameters();
		}

		$this->assertEquals($url, ErrorPhpLib::hideSecret('post', 'url', $url), 'la déclaration est oubliée');

	}

	/**
	 * Une page jouée une seconde fois dans le processus cache de nouveau ce qu'elle déclare, la déclaration
	 * oubliée entre les deux : `require_once` ne rejoue pas le haut du fichier, `Page::includeFile()` la
	 * rejoue par `hideParametersOf()`.
	 */
	public function testAPageDeclaresAgainOnEachRun(): void {

		$url = 'https://hooks.exemple.fr/a';
		$file = tempnam(sys_get_temp_dir(), 'page');

		file_put_contents($file, '<?php \\dev\\ErrorPhpLib::hideParameter(\'url\');');

		try {

			require_once $file;
			ErrorPhpLib::resetHiddenParameters();

			$this->assertEquals($url, ErrorPhpLib::hideSecret('post', 'url', $url), 'témoin : la déclaration est oubliée entre deux pages');

			ErrorPhpLib::hideParametersOf($file);

			$this->assertEquals(ErrorPhpLib::HIDDEN_VALUE, ErrorPhpLib::hideSecret('post', 'url', $url), 'la page rejouée cache de nouveau son nom');

		} finally {
			ErrorPhpLib::resetHiddenParameters();
			unlink($file);
		}

	}

	/**
	 * Une trace dit ce qu'était chaque argument, jamais ce qu'il contenait.
	 *
	 * `buildTrace()` posait la clé `args` quand la propriété du module s'appelle `arguments` : la clé
	 * inconnue était jetée sans bruit à l'insertion, et la colonne est restée vide sur ses 112 728
	 * lignes depuis l'import du cadriciel (`0d79b3a6c`, 17/06/2025). D'où la comparaison aux
	 * propriétés du module plutôt qu'au nom écrit en dur : c'est ce décalage-là qui doit échouer.
	 */
	public function testATraceDescribesItsArgumentsWithoutTheirValues(): void {

		$trace = [
			[
				'file' => '/a.php',
				'line' => 12,
				'class' => 'user\ConnectionLib',
				'function' => 'doLogIn',
				'args' => ['jean@exemple.fr', 'MonMotDePasse2026', NULL, 12, ['a', 'b'], new \user\User()],
			],
		];

		$method = new \ReflectionMethod(ErrorPhpLib::class, 'buildTrace');
		$eErrorTrace = $method->invoke(NULL, new Error(['class' => NULL]), $trace)[0];

		$this->assertEquals(
			['string(15)', 'string(17)', 'null', 'int', 'array(2)', 'user\User'],
			unserialize($eErrorTrace['arguments']),
			'chaque argument est décrit par son type et sa taille, et le mot de passe n\'apparaît pas'
		);

		$this->assertEquals(
			[],
			array_diff(array_keys($eErrorTrace), ErrorTrace::model()->getProperties()),
			'chaque clé construite est une propriété du module, sans quoi elle est jetée sans bruit à l\'insertion'
		);

	}

	/**
	 * La trace affichée porte les arguments décrits, et jamais ceux d'un `debug_backtrace()` brut :
	 * les panneaux SQL et cache en passent un tel quel, avec les valeurs dedans.
	 */
	public function testTheDisplayedTraceShowsDescriptionsOnly(): void {

		$described = [['file' => '/a.php', 'line' => 12, 'class' => 'X', 'function' => 'y', 'arguments' => serialize(['int', 'string(4)'])]];

		$this->assertTrue(str_contains(TraceLib::getHttp($described), 'X::y(int, string(4))'), 'les arguments décrits sont affichés');

		$raw = [['file' => '/a.php', 'line' => 12, 'class' => 'X', 'function' => 'y', 'args' => ['MonMotDePasse2026']]];

		$this->assertTrue(str_contains(TraceLib::getHttp($raw), 'X::y()'), 'un backtrace brut n\'affiche aucun argument');
		$this->assertFalse(str_contains(TraceLib::getHttp($raw), 'MonMotDePasse2026'), 'sa valeur n\'apparaît nulle part');

	}

	/**
	 * Le masquage est branché sur la construction, et non seulement disponible : la collection est
	 * relue comme l'écran d'administration la relit, par `unserialize()`.
	 */
	public function testTheBuiltParametersCarryNoSecret(): void {

		[$get, $post, $cookie] = [$_GET, $_POST, $_COOKIE];

		$_GET = ['id' => '322'];
		$_POST = ['password' => 'MonMotDePasse2026'];
		$_COOKIE = ['sessionprod' => '0123456789abcdef', 'autologin' => 'cle.12'];

		$method = new \ReflectionMethod(ErrorPhpLib::class, 'buildParameter');
		$cErrorParameter = $method->invoke(NULL, new Error());

		$values = [];

		foreach($cErrorParameter as $eErrorParameter) {
			$values[$eErrorParameter['type'].'.'.$eErrorParameter['name']] = unserialize($eErrorParameter['value']);
		}

		[$_GET, $_POST, $_COOKIE] = [$get, $post, $cookie];

		$this->assertEquals(
			[
				'get.id' => '322',
				'post.password' => ErrorPhpLib::HIDDEN_VALUE,
				'cookie.sessionprod' => ErrorPhpLib::HIDDEN_VALUE,
				'cookie.autologin' => ErrorPhpLib::HIDDEN_VALUE,
			],
			$values,
			'les quatre paramètres sont enregistrés, seul celui qui n\'authentifie rien garde sa valeur'
		);

	}

}
?>
