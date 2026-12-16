<?php
namespace dev;

/**
 * \api\RateLimitLib::validateReached() est appelée avant que l'appel en cours soit enregistré : le
 * compte qu'elle lit est celui des appels déjà passés, donc atteindre le plafond suffit à refuser.
 * Comparé avec `>`, il laissait passer un appel de plus que le plafond annoncé, 31 par minute et
 * 501 par jour. La minute était aussi calée sur l'horloge, ce qui laissait 62 appels en quelques
 * secondes à cheval sur deux minutes ; elle glisse désormais sur les 60 dernières secondes, y compris
 * au passage de minuit, où le jour, lui, repart de zéro comme l'annonce son message.
 *
 * La transaction couvre le fichier entier : chaque cas prend sa propre référence, qu'aucune structure
 * ne porte.
 *
 * Lancement : dev/test package=dev file=ApiRateLimit
 */
class ApiRateLimitTest extends TransactionTest {

	const REFERENCE_MINUTE = 999100;
	const REFERENCE_SLIDING = 999101;
	const REFERENCE_MIDNIGHT = 999102;
	const REFERENCE_DAY = 999103;
	const REFERENCE_FACTOR_MINUTE = 999104;
	const REFERENCE_FACTOR_DAY = 999105;
	const REFERENCE_FACTOR_UNLIMITED = 999106;

	private ?\Closure $dayLimitResolverInitial;
	private int $rateLimitFactorInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new \api\RateLimitModel();
	}

	/**
	 * Le plafond du jour que l'application branche lit l'offre de la structure, et aucune ne porte ces
	 * références : le cas éprouve le compte des appels, avec le plafond du cadriciel. Le setter ne rend
	 * pas le résolveur qu'il remplace, d'où la lecture de la propriété pour le remettre. Le facteur repart
	 * de sa valeur sans réglage, celle de la production, quelle que soit l'installation qui joue le test.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->dayLimitResolverInitial = new \ReflectionProperty(\api\ApiSetting::class, 'dayLimitResolver')->getValue();

		\api\ApiSetting::setDayLimitResolver(fn(int $reference): int => \api\ApiSetting::RATE_LIMIT_DAY);

		$rateLimitFactor = new \ReflectionProperty(\api\ApiSetting::class, 'rateLimitFactor');

		$this->rateLimitFactorInitial = $rateLimitFactor->getValue();

		$rateLimitFactor->setValue(NULL, $rateLimitFactor->getDefaultValue());

	}

	public function tearDown(): void {

		new \ReflectionProperty(\api\ApiSetting::class, 'dayLimitResolver')->setValue(NULL, $this->dayLimitResolverInitial);
		\api\ApiSetting::setRateLimitFactor($this->rateLimitFactorInitial);

		parent::tearDown();

	}

	public function testMinuteLimitIsTheAnnouncedOne(): void {

		$this->setClock('2026-06-15 10:00:30');

		$this->seed(self::REFERENCE_MINUTE, '2026-06-15 10:00:10', \api\ApiSetting::RATE_LIMIT_MINUTE - 1);

		$this->assertAccepted(self::REFERENCE_MINUTE, 'le trentième appel de la minute');

		$this->seed(self::REFERENCE_MINUTE, '2026-06-15 10:00:20', 1);

		$this->assertRefused(self::REFERENCE_MINUTE, 'rate_limit_minute', 'le trente et unième appel de la minute');

	}

	/** Les appels de la fin de la minute précédente comptent encore, et sortent du compte 60 secondes plus tard. */
	public function testMinuteWindowSlides(): void {

		$this->seed(self::REFERENCE_SLIDING, '2026-06-15 10:00:50', \api\ApiSetting::RATE_LIMIT_MINUTE);

		$this->setClock('2026-06-15 10:01:05');
		$this->assertRefused(self::REFERENCE_SLIDING, 'rate_limit_minute', 'quinze secondes après, dans la minute suivante');

		$this->setClock('2026-06-15 10:01:49');
		$this->assertRefused(self::REFERENCE_SLIDING, 'rate_limit_minute', 'cinquante-neuf secondes après');

		$this->setClock('2026-06-15 10:01:50');
		$this->assertAccepted(self::REFERENCE_SLIDING, 'soixante secondes après');

	}

	/** Au passage de minuit, la minute garde les appels de la veille, et le jour repart de zéro. */
	public function testMinuteWindowCrossesMidnight(): void {

		$this->seed(self::REFERENCE_MIDNIGHT, '2026-06-15 23:59:50', \api\ApiSetting::RATE_LIMIT_MINUTE);

		$this->setClock('2026-06-16 00:00:10');

		$this->assertRefused(self::REFERENCE_MIDNIGHT, 'rate_limit_minute', 'vingt secondes après minuit');
		$this->assertEquals(0, \api\RateLimitLib::getLimitsReached(self::REFERENCE_MIDNIGHT)['day'], 'le jour repart de zéro');

	}

	public function testDayLimitIsTheAnnouncedOne(): void {

		$this->setClock('2026-06-15 18:00:00');

		$limit = \api\ApiSetting::getDayLimit(self::REFERENCE_DAY);

		$this->seed(self::REFERENCE_DAY, '2026-06-15 08:00:00', $limit - 1);

		$this->assertAccepted(self::REFERENCE_DAY, 'le dernier appel du jour');

		$this->seed(self::REFERENCE_DAY, '2026-06-15 09:00:00', 1);

		$this->assertRefused(self::REFERENCE_DAY, 'rate_limit_day', 'un appel au-delà du plafond du jour');

	}

	public function testWithoutFactorLimitsAreTheConstants(): void {

		$this->assertEquals(\api\ApiSetting::RATE_LIMIT_MINUTE, \api\ApiSetting::getMinuteLimit(), 'la minute sans facteur');
		$this->assertEquals(\api\ApiSetting::RATE_LIMIT_DAY, \api\ApiSetting::getDayLimit(self::REFERENCE_DAY), 'le jour sans facteur');
		$this->assertEquals([\api\ApiSetting::RATE_LIMIT_SECOND, \api\ApiSetting::RATE_LIMIT_MINUTE, \api\ApiSetting::RATE_LIMIT_DAY], $this->getLimits(FALSE), 'les plafonds d\'une clé sans facteur');

	}

	public function testFactorRaisesMinute(): void {

		\api\ApiSetting::setRateLimitFactor(10);

		$this->setClock('2026-06-15 10:00:30');

		$this->seed(self::REFERENCE_FACTOR_MINUTE, '2026-06-15 10:00:05', \api\ApiSetting::RATE_LIMIT_MINUTE);

		$this->assertAccepted(self::REFERENCE_FACTOR_MINUTE, 'le trente et unième appel de la minute, sous le facteur');

		$this->seed(self::REFERENCE_FACTOR_MINUTE, '2026-06-15 10:00:10', \api\ApiSetting::RATE_LIMIT_MINUTE * 10 - \api\ApiSetting::RATE_LIMIT_MINUTE - 1);

		$this->assertAccepted(self::REFERENCE_FACTOR_MINUTE, 'le dernier appel de la minute, sous le facteur');

		$this->seed(self::REFERENCE_FACTOR_MINUTE, '2026-06-15 10:00:20', 1);

		$this->assertRefused(self::REFERENCE_FACTOR_MINUTE, 'rate_limit_minute', 'un appel au-delà de la minute multipliée');

	}

	public function testFactorRaisesDay(): void {

		\api\ApiSetting::setRateLimitFactor(10);

		$this->setClock('2026-06-15 18:00:00');

		$this->assertEquals(\api\ApiSetting::RATE_LIMIT_DAY * 10, \api\ApiSetting::getDayLimit(self::REFERENCE_FACTOR_DAY), 'le jour résolu, multiplié');

		$this->seed(self::REFERENCE_FACTOR_DAY, '2026-06-15 08:00:00', \api\ApiSetting::RATE_LIMIT_DAY * 10 - 1);

		$this->assertAccepted(self::REFERENCE_FACTOR_DAY, 'le dernier appel du jour multiplié');

		$this->seed(self::REFERENCE_FACTOR_DAY, '2026-06-15 09:00:00', 1);

		$this->assertRefused(self::REFERENCE_FACTOR_DAY, 'rate_limit_day', 'un appel au-delà du jour multiplié');

	}

	public function testFactorKeepsUnlimitedDay(): void {

		\api\ApiSetting::setRateLimitFactor(10);
		\api\ApiSetting::setDayLimitResolver(fn(int $reference): int => PHP_INT_MAX);

		$this->setClock('2026-06-15 18:00:00');

		$this->assertTrue(\api\ApiSetting::getDayLimit(self::REFERENCE_FACTOR_UNLIMITED) === PHP_INT_MAX, 'une structure sans plafond le reste sous le facteur');

		$this->seed(self::REFERENCE_FACTOR_UNLIMITED, '2026-06-15 08:00:00', \api\ApiSetting::RATE_LIMIT_DAY * 100);

		$this->assertAccepted(self::REFERENCE_FACTOR_UNLIMITED, 'cent fois le plafond du cadriciel, sans plafond');

	}

	/** La seconde d'une clé et tous les plafonds d'un jeton officiel restent ceux des constantes. */
	public function testFactorLeavesSecondAndOfficial(): void {

		\api\ApiSetting::setRateLimitFactor(10);

		$this->assertEquals([\api\ApiSetting::RATE_LIMIT_SECOND, \api\ApiSetting::RATE_LIMIT_MINUTE * 10, \api\ApiSetting::RATE_LIMIT_DAY * 10], $this->getLimits(FALSE), 'une clé sous le facteur');
		$this->assertEquals([\api\ApiSetting::RATE_LIMIT_USER_SECOND, \api\ApiSetting::RATE_LIMIT_USER_MINUTE, \api\ApiSetting::RATE_LIMIT_USER_DAY], $this->getLimits(TRUE), 'un jeton officiel sous le facteur');

	}

	/**
	 * `validate()` ne compte rien en dev : les plafonds se lisent là où `validateAccessToken()` les prend.
	 */
	private function getLimits(bool $isOfficial): array {

		$eAccessToken = new \api\AccessToken([
			'client' => new \api\Client(['isOfficial' => $isOfficial]),
			'reference' => self::REFERENCE_FACTOR_MINUTE,
			'user' => new \user\User()
		]);

		return new \ReflectionMethod(\api\RateLimitLib::class, 'getLimits')->invoke(NULL, $eAccessToken);

	}

	private function seed(int $reference, string $datetime, int $calls): void {

		\api\RateLimitLib::create(new \api\RateLimit([
			'reference' => $reference,
			'timestamp' => strtotime($datetime),
			'calls' => $calls
		]));

	}

	private function assertAccepted(int $reference, string $message): void {

		try {
			\api\RateLimitLib::validateReached($reference);
			$this->assertTrue(TRUE, $message);
		} catch(\RateLimitApiException $e) {
			$this->assertFail($message.' : refusé en '.$e->getCode());
		}

	}

	private function assertRefused(int $reference, string $code, string $message): void {

		try {
			\api\RateLimitLib::validateReached($reference);
			$this->assertFail($message.' : accepté');
		} catch(\RateLimitApiException $e) {
			$this->assertEquals($code, $e->getCode(), $message);
			$this->assertEquals(429, $e->getStatusCode(), $message);
		}

	}

}
?>
