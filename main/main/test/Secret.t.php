<?php
namespace main;

/**
 * Ce que `main/secret` ajoute au secret d'une installation de dev : une instruction par clé absente, d'une valeur
 * tirée à chaque appel, sans toucher à ce que le secret pose déjà.
 *
 * Les réglages lus par `SecretLib::getMissing()` se retirent le temps d'un cas, puis se remettent. Aucun cas ne
 * touche la base ni le réseau, ni le secret de la machine : le secret complété est un fichier temporaire.
 *
 * Lancement : dev/test package=main file=Secret
 */
class SecretTest extends \Test {

	public function testEveryAbsentKeyIsMissing(): void {

		$all = array_merge(
			array_map(fn(string $name) => 'main\\MainSetting::$crypt:'.$name, SecretLib::CRYPT),
			['main\\MainSetting::$hmacKeys'],
			array_map(fn(string $name) => 'Lime::setRemoteKey:'.$name, SecretLib::REMOTE),
			['api\\ApiSetting::$encryptionKey']
		);

		$this->withSettings([], [], NULL, '', function() use($all) {
			$this->assertEquals($all, SecretLib::getMissing(), 'un secret tiré de l\'exemple, sans aucune clé, les demande toutes');
		});

		$this->withSettings(['user' => ''] + array_fill_keys(SecretLib::CRYPT, 'x'), ['x'], 'x', 'x', function() {
			$this->assertEquals(['main\\MainSetting::$crypt:user'], SecretLib::getMissing(), 'une clé posée vide reste à tirer, une clé posée ne se redemande pas');
		});

		$this->withSettings(array_fill_keys(SecretLib::CRYPT, 'x'), ['x'], 'x', 'x', function() {
			$this->assertEquals([], SecretLib::getMissing(), 'un secret complet ne demande rien');
		});

	}

	public function testCompleteKeepsTheSecretAndAddsOneLinePerKey(): void {

		$missing = ['main\\MainSetting::$crypt:user', 'main\\MainSetting::$hmacKeys', 'Lime::setRemoteKey:selling', 'api\\ApiSetting::$encryptionKey'];
		$expected = [
			'/^\\\\main\\\\MainSetting::\$crypt\[\'user\'\] = \'([0-9a-f]{64})\';$/',
			'/^\\\\main\\\\MainSetting::\$hmacKeys = \[\'([0-9a-f]{64})\'\];$/',
			'/^Lime::setRemoteKey\(\'selling\', \'([0-9a-f]{64})\'\);$/',
			'/^\\\\api\\\\ApiSetting::\$encryptionKey = \'([0-9a-f]{64})\';$/',
		];

		foreach([
			["<?php\ndefine('LIME_ENV', ENV_DEV);\n", "", 'un secret sans balise fermante'],
			["<?php\ndefine('LIME_ENV', ENV_DEV);\n", "?>\n", 'un secret qui finit par sa balise fermante'],
			["<?php\n\\map\\MapSetting::\$mapboxToken = 'a?>b';\n", "", 'un secret sans balise fermante dont une valeur porte ?>'],
		] as [$before, $after, $what]) {

			$path = tempnam(sys_get_temp_dir(), 'otf-secret-');

			try {

				file_put_contents($path, $before.$after);

				SecretLib::complete($path, $missing);

				$content = file_get_contents($path);

				$this->assertTrue(str_starts_with($content, $before), $what.' : ce qu\'il posait reste à l\'octet');
				$this->assertTrue(str_ends_with($content, "\n".$after), $what.' : les clés s\'ajoutent avant sa fin');

				$lines = array_values(array_filter(explode("\n", substr($content, strlen($before), strlen($content) - strlen($before) - strlen($after))), fn(string $line) => $line !== '' and str_starts_with($line, '//') === FALSE));

				$this->assertEquals(count($missing), count($lines), $what.' : une instruction par clé');

				$values = [];

				foreach($expected as $position => $pattern) {
					$this->assertEquals(1, preg_match($pattern, $lines[$position] ?? '', $match), $what.' : '.$missing[$position].' est posée sous sa forme');
					$values[] = $match[1] ?? NULL;
				}

				$this->assertEquals(count($missing), count(array_unique(array_filter($values))), $what.' : chaque clé a sa propre valeur');

			} finally {
				unlink($path);
			}

		}

	}

	/**
	 * Joue `$check` sous ces réglages, puis remet ceux d'avant. Une clé de route remise reprend la valeur qu'elle
	 * rendait, celle du secret ou celle du repli des tests.
	 */
	private function withSettings(array $crypt, array $hmacKeys, ?string $remote, string $encryptionKey, \Closure $check): void {

		$cryptBefore = MainSetting::$crypt;
		$hmacKeysBefore = MainSetting::$hmacKeys;
		$encryptionKeyBefore = \api\ApiSetting::$encryptionKey;
		$remoteBefore = array_combine(SecretLib::REMOTE, array_map(\Lime::getRemoteKey(...), SecretLib::REMOTE));

		try {

			MainSetting::$crypt = $crypt;
			MainSetting::$hmacKeys = $hmacKeys;
			\api\ApiSetting::$encryptionKey = $encryptionKey;

			foreach(SecretLib::REMOTE as $name) {
				\Lime::setRemoteKey($name, $remote);
			}

			$check();

		} finally {

			MainSetting::$crypt = $cryptBefore;
			MainSetting::$hmacKeys = $hmacKeysBefore;
			\api\ApiSetting::$encryptionKey = $encryptionKeyBefore;

			foreach($remoteBefore as $name => $value) {
				\Lime::setRemoteKey($name, $value);
			}

		}

	}

}
?>
