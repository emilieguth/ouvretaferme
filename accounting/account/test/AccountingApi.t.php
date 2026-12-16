<?php
namespace account;

/**
 * Base des tests qui jouent une route de l'API comptable sur les quatre régimes : `eachRegime()` vit dans
 * `AccountingTest`, l'appel dans `\dev\ApiTest`, et les deux bases ne se composent pas, chacune portant sa
 * transaction. L'appel est donc recopié de `\dev\ApiTest::callApi()`, réduit aux réponses JSON et aux
 * réponses vides que rendent les routes comptables d'écriture, et le jeton de dev posé comme
 * `\dev\ApiTest::init()` le pose.
 *
 * Lancement : dev/test package=<package> file=<Fichier>
 */
abstract class AccountingApiTest extends AccountingTest {

	public function setUp(): void {

		parent::setUp();

		// `ApiData::authorized()` relit la structure par son id, et `isConnected()` court-circuite la reconnexion :
		// la structure connectée doit porter la sélection complète, que `AccountingTest` ne charge pas
		\structure\Structure::setConnected(\structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get());

		\api\ApiSetting::$devAccessToken = fn() => new \api\AccessToken([
			'client' => new \api\Client(['isOfficial' => FALSE]),
			'reference' => $this->eStructure['id'],
			'user' => (\api\ApiSetting::$devAccessTokenUser)($this->eStructure['id']),
		]);

		\user\ThrottleLib::clear('api-ip', getIp());

	}

	/**
	 * Le régime de tous les exercices de la structure et son assujettissement. Sans `build()` : le régime d'un
	 * exercice se choisit à son ouverture, et le cas ne veut que l'état sur lequel il joue la route.
	 */
	protected function setRegime(string $accountingMode, bool $hasVat): void {

		\financialYear\FinancialYear::model()
			->whereId('>', 0)
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
			]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	protected static function getRegimeLabel(string $accountingMode, bool $hasVat): string {
		return $accountingMode.($hasVat ? ', assujettie : ' : ', non assujettie : ');
	}

	/**
	 * L'exercice clos du décor (F1 : 2024 et 2025 clos par la clôture de l'écran). Le cas échoue en le
	 * nommant s'il manque, au lieu de passer sans rien vérifier.
	 */
	protected function getClosedFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		$this->assertTrue($eFinancialYear->notEmpty() and $eFinancialYear->isClosed(), 'décor : l\'exercice 2025 de la structure '.static::STRUCTURE.' est clos');

		return $eFinancialYear;

	}

	/** Recopie de `\dev\ApiTest::callApi()`, réduite aux réponses JSON et vides des routes comptables. */
	protected function callApi(string $method, string $route, array $body = [], array $get = []): array {

		// `\dev\ApiTestInput` est déclarée dans le fichier de `\dev\ApiTest` (framework/dev/test/Api.t.php), que rien
		// d'autre ne charge quand ce fichier tourne seul
		class_exists(\dev\ApiTest::class);

		new \ReflectionProperty(\Route::class, 'requestMethod')->setValue(NULL, $method);

		$_GET = $get;

		header('HTTP/1.0 200 OK');

		$hasBody = in_array($method, ['POST', 'PUT', 'PATCH']);

		if($hasBody) {
			\dev\ApiTestInput::set(json_encode($body));
		}

		try {

			\ApiRoute::run(\dev\ApiTest::VERSION, $route);

			return ['status' => http_response_code(), 'body' => NULL];

		} catch(\JsonAction $action) {

			return ['status' => http_response_code(), 'body' => new \ReflectionProperty($action, 'data')->getValue($action)];

		} catch(\VoidAction) {

			return ['status' => http_response_code(), 'body' => NULL];

		} finally {

			if($hasBody) {
				\dev\ApiTestInput::restore();
			}

		}

	}

}
?>
