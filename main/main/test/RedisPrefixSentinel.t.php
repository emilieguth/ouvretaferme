<?php
namespace main;

/**
 * La démo et le bac à sable partagent le Redis de leur serveur. Chacune y range ses sessions et ses caches sous son
 * préfixe, que le code pose au démarrage (`MainSetting::REDIS_PREFIX`, décidé le 2026-11-21) : un secret réécrit qui
 * l'oublierait, ou prendrait celui de l'autre, donnerait à chacune les sessions de l'autre, et la bascule de la nuit
 * de la démo, qui vide les clés sous `demo:`, viderait aussi celles du bac à sable.
 *
 * Le test lit le démarrage (main/Lime.s.php), que la dev ne joue sous aucun des deux environnements : le préfixe est
 * la première instruction du bloc de chaque installation, que le secret précède, et aucune autre ligne ne le change
 * ensuite. Celle de l'import à blanc (`OTF_BLANK`) en est la seule exception : seul un test de la dev le lance
 * (connector/edi/test/Receive.t.php), et il ne se joue ni sur la démo ni sur le bac à sable.
 *
 * Non joué ici : le démarrage sous l'environnement de la démo ou du bac à sable, et les clés présentes sur leur
 * serveur.
 *
 * Lancement : dev/test package=main file=RedisPrefixSentinel
 */
class RedisPrefixSentinelTest extends \Test {

	const FILE = 'main/Lime.s.php';

	/** Le secret, puis chaque bloc d'installation suivi de sa première instruction, sans les espaces. */
	const SECRET_FORM = 'require_onceLime::getPath().\'/secret.c.php\';';
	const BLOCK_FORMS = [
		ENV_DEMO => 'if(OTF_DEMO){RedisCache::setPrefix(\main\MainSetting::REDIS_PREFIX[ENV_DEMO]);',
		ENV_SANDBOX => 'if(LIME_ENV===ENV_SANDBOX){RedisCache::setPrefix(\main\MainSetting::REDIS_PREFIX[ENV_SANDBOX]);',
	];
	const BLANK_FORM = 'RedisCache::setPrefix(\'blank:\');';

	public function testOnePrefixPerInstallation(): void {

		$this->assertEquals([ENV_DEMO, ENV_SANDBOX], array_keys(MainSetting::REDIS_PREFIX), 'un préfixe pour la démo et un pour le bac à sable, les deux installations qui partagent un Redis');

		foreach(MainSetting::REDIS_PREFIX as $environment => $prefix) {
			$this->assertEquals(1, preg_match('/^[a-z][a-z-]*:$/', $prefix), 'le préfixe de '.$environment.' est un nom suivi de deux-points, jamais vide');
		}

		$this->assertEquals(count(MainSetting::REDIS_PREFIX), count(array_unique(MainSetting::REDIS_PREFIX)), 'la démo et le bac à sable ne partagent pas leur préfixe');
		$this->assertFalse(in_array('blank:', MainSetting::REDIS_PREFIX, TRUE), 'ni l\'un ni l\'autre ne prend celui de l\'import à blanc');

	}

	public function testSetAtStartAfterSecret(): void {

		$this->assertEquals([], self::getDefects(file_get_contents(LIME_DIRECTORY.'/'.self::FILE)), 'le démarrage ne pose plus le préfixe Redis de chaque installation, première instruction de son bloc après le secret');

	}

	public function testDetectors(): void {

		$secret = 'require_once Lime::getPath().\'/secret.c.php\';';
		$demo = 'if(OTF_DEMO) { RedisCache::setPrefix(\main\MainSetting::REDIS_PREFIX[ENV_DEMO]); $a = 1; }';
		$sandbox = 'if(LIME_ENV === ENV_SANDBOX) {'."\n\n\t".'RedisCache::setPrefix(\main\MainSetting::REDIS_PREFIX[ENV_SANDBOX]); }';
		$blank = 'if(OTF_BLANK) { RedisCache::setPrefix(\'blank:\'); }';

		$this->assertEquals([], self::getDefects('<?php '.$secret.' '.$demo.' '.$sandbox.' '.$blank), 'les deux blocs après le secret');
		$this->assertEquals(1, count(self::getDefects('<?php '.$demo.' '.$secret.' '.$sandbox.' '.$blank)), 'un bloc avant le secret');
		$this->assertEquals(1, count(self::getDefects('<?php '.$secret.' if(OTF_DEMO) { $a = 1; RedisCache::setPrefix(\main\MainSetting::REDIS_PREFIX[ENV_DEMO]); } '.$sandbox)), 'le préfixe après une autre instruction');
		$this->assertEquals(1, count(self::getDefects('<?php '.$secret.' '.$demo)), 'le bloc du bac à sable sans préfixe');
		$this->assertEquals(1, count(self::getDefects('<?php '.$secret.' '.$demo.' '.str_replace('[ENV_SANDBOX]', '[ENV_DEMO]', $sandbox))), 'le bac à sable sous le préfixe de la démo');
		$this->assertEquals(1, count(self::getDefects('<?php '.$secret.' '.$demo.' '.$sandbox.' RedisCache::setPrefix(\'x:\');')), 'un préfixe posé ensuite');
		$this->assertEquals(1, count(self::getDefects('<?php '.$secret.' '.$secret.' '.$demo.' '.$sandbox)), 'deux secrets');

	}

	/**
	 * Ce qui manque au démarrage donné, une phrase par défaut.
	 * @return list<string>
	 */
	private static function getDefects(string $code): array {

		$text = preg_replace('/\s+/', '', $code);
		$defects = [];

		if(substr_count($text, self::SECRET_FORM) !== 1) {
			return ['le secret n\'est pas chargé une fois'];
		}

		$secret = strpos($text, self::SECRET_FORM);

		foreach(self::BLOCK_FORMS as $environment => $form) {

			$position = strpos($text, $form);

			if($position === FALSE) {
				$defects[] = 'le bloc de '.$environment.' ne commence pas par son préfixe';
			} else if($position < $secret) {
				$defects[] = 'le bloc de '.$environment.' précède le secret';
			}

		}

		if($defects === [] and substr_count($text, 'setPrefix(') !== count(self::BLOCK_FORMS) + substr_count($text, self::BLANK_FORM)) {
			$defects[] = 'un autre préfixe est posé au démarrage';
		}

		return $defects;

	}

}
?>
