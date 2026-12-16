<?php
namespace company;

/**
 * Les taux de référence de l'euro publiés par la BCE, qui convertissent un justificatif en devise.
 *
 * Un taux enregistré ne se réécrit jamais : la BCE ne révise pas ses taux, et une écriture peut avoir
 * été proposée sur lui. Un taux reçu qui diffère de celui de la base se signale, sans rien écrire, et
 * un flux détourné ne peut donc qu'ajouter des jours.
 */
class ExchangeRateLib extends ExchangeRateCrud {

	// Pas de réponse 200
	const FAILED_HTTP = 'http';

	// Un flux qui ne se lit pas, ou sans aucun jour publié
	const FAILED_READ = 'read';

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['currency', 'date', 'rate'];
	}

	/**
	 * Le taux du jour, ou celui du dernier jour publié avant lui, la BCE ne publiant ni le week-end ni
	 * les jours fériés TARGET. Le taux de la dette en devise est le « dernier cours du change » (PCG,
	 * art. 420-5) et celui de la TVA le dernier taux publié par la BCE au jour de l'exigibilité
	 * (BOI-TVA-DECLA-30-20-20-10 § 390). Rien au-delà de `EXCHANGE_RATE_DELAY` jours.
	 */
	public static function getByDate(string $currency, string $date): ExchangeRate {

		return ExchangeRate::model()
			->select(ExchangeRate::getSelection())
			->whereCurrency($currency)
			->whereDate('<=', $date)
			->whereDate('>', date('Y-m-d', strtotime($date.' - '.CompanySetting::EXCHANGE_RATE_DELAY.' days')))
			->sort(['date' => SORT_DESC])
			->get();

	}

	/**
	 * Les taux de `getByDate()` pour plusieurs devises et plusieurs dates, lus en une requête : une liste de
	 * justificatifs en devise ne relit pas le sien rang par rang. `$dates` range les dates par devise, et le
	 * résultat rend, rangé de même, le taux de chaque date, vide quand `getByDate()` n'en trouve pas.
	 */
	public static function getByDates(array $dates): array {

		$dates = array_filter(array_map(fn(array $currencyDates) => array_values(array_unique($currencyDates)), $dates));

		if($dates === []) {
			return [];
		}

		$all = array_merge(...array_values($dates));

		$cExchangeRate = ExchangeRate::model()
			->select(ExchangeRate::getSelection())
			->whereCurrency('IN', array_keys($dates))
			->whereDate('<=', max($all))
			->whereDate('>', date('Y-m-d', strtotime(min($all).' - '.CompanySetting::EXCHANGE_RATE_DELAY.' days')))
			->sort(['date' => SORT_DESC])
			->getCollection();

		$rates = [];

		foreach($dates as $currency => $currencyDates) {

			foreach($currencyDates as $date) {

				$floor = date('Y-m-d', strtotime($date.' - '.CompanySetting::EXCHANGE_RATE_DELAY.' days'));

				$rates[$currency][$date] = $cExchangeRate->find(fn(ExchangeRate $eExchangeRate) => (
					$eExchangeRate['currency'] === $currency and
					$eExchangeRate['date'] <= $date and
					$eExchangeRate['date'] > $floor
				), limit: 1, default: new ExchangeRate());

			}

		}

		return $rates;

	}

	/**
	 * Le passage du soir : le jour publié, puis les 90 derniers jours quand un jour ouvré manque entre le
	 * dernier enregistré et celui-ci, un passage ayant été manqué.
	 */
	public static function synchronize(): array {

		$report = self::getReport();

		$rows = self::download(CompanySetting::EXCHANGE_RATE_DAILY_URL, CompanySetting::EXCHANGE_RATE_TIMEOUT, $report);

		if($rows === NULL) {
			return $report;
		}

		$hasGap = self::hasGap(max(array_column($rows, 'date')));

		self::save($rows, $report);

		if($hasGap) {

			$rows = self::download(CompanySetting::EXCHANGE_RATE_RECENT_URL, CompanySetting::EXCHANGE_RATE_TIMEOUT, $report);

			if($rows !== NULL) {
				self::save($rows, $report);
			}

		}

		return $report;

	}

	/**
	 * Tout l'historique depuis 1999, une fois. Rejouable : les jours déjà enregistrés sont comptés et
	 * laissés tels quels.
	 */
	public static function importHistory(): array {

		$report = self::getReport();

		$rows = self::download(CompanySetting::EXCHANGE_RATE_HISTORY_URL, CompanySetting::EXCHANGE_RATE_HISTORY_TIMEOUT, $report);

		if($rows !== NULL) {
			self::save($rows, $report);
		}

		return $report;

	}

	/**
	 * Ce qu'un passage a fait. `conflicts` porte les taux reçus qui diffèrent de ceux de la base,
	 * `refused` les lignes que `build()` refuse, `failed` les flux qui n'ont rien donné, par adresse.
	 */
	public static function getReport(): array {

		return [
			'created' => 0,
			'existing' => 0,
			'conflicts' => [],
			'refused' => [],
			'failed' => [],
		];

	}

	public static function isReportClean(array $report): bool {
		return ($report['conflicts'] === [] and $report['refused'] === [] and $report['failed'] === []);
	}

	private static function download(string $url, int $timeout, array &$report): ?array {

		$content = self::fetch($url, $timeout);

		if($content === NULL) {
			$report['failed'][$url] = self::FAILED_HTTP;
			return NULL;
		}

		$rows = self::read($content);

		if($rows === NULL) {
			$report['failed'][$url] = self::FAILED_READ;
			return NULL;
		}

		return $rows;

	}

	/**
	 * L'appel sur le modèle de `\map\ReliefLib::call()` : ni redirection, qui mènerait ailleurs qu'à la
	 * BCE, ni en-tête Referer, qui nommerait le site appelant, et une réponse autre que 200 vaut un
	 * échec.
	 *
	 * Le corps se borne comme dans `\util\CrawlLib::getOptions()` : CURLOPT_MAXFILESIZE refuse une taille
	 * annoncée, et l'écrivain coupe un corps envoyé sans `Content-Length`, que libcurl laisse passer
	 * avant 8.4.0. Rendre moins d'octets qu'on n'en reçoit fait échouer curl_exec(). PHP applique les
	 * options dans l'ordre et CURLOPT_RETURNTRANSFER remplace l'écrivain : posé avant lui, il n'est plus
	 * ajouté par CurlLib::prepare() après.
	 */
	private static function fetch(string $url, int $timeout): ?string {

		$curl = new \util\CurlLib();

		$body = '';

		try {

			$curl->exec($url, [], options: [
				CURLOPT_RETURNTRANSFER => TRUE,
				CURLOPT_TIMEOUT => $timeout,
				CURLOPT_CONNECTTIMEOUT => CompanySetting::EXCHANGE_RATE_TIMEOUT,
				CURLOPT_FOLLOWLOCATION => FALSE,
				CURLOPT_MAXFILESIZE => CompanySetting::EXCHANGE_RATE_MAX_SIZE,
				CURLOPT_WRITEFUNCTION => function($curl, string $chunk) use(&$body): int {

					if(strlen($body) + strlen($chunk) > CompanySetting::EXCHANGE_RATE_MAX_SIZE) {
						return 0;
					}

					$body .= $chunk;

					return strlen($chunk);

				},
				CURLOPT_REFERER => '',
				CURLOPT_HTTPHEADER => ['Referer:'],
			]);

		} catch(\Exception) {
			return NULL;
		}

		if($curl->getLastInfos()['httpCode'] !== 200) {
			return NULL;
		}

		return $body;

	}

	/**
	 * Les lignes d'un flux de la BCE, jour après jour, telles que reçues : `build()` les juge ensuite.
	 * NULL quand le flux ne se lit pas ou ne porte aucun jour. `LIBXML_NONET` interdit au parseur toute
	 * lecture réseau, et sans `LIBXML_NOENT` aucune entité externe n'est substituée : un attribut qui en
	 * appelle une rend le flux illisible.
	 *
	 * @return array<int, array{currency: string, date: string, rate: string}>|null
	 */
	public static function read(string $content): ?array {

		// Les erreurs d'un flux illisible se rendent par le NULL, pas en avertissements
		$errors = libxml_use_internal_errors(TRUE);

		$xml = simplexml_load_string($content, options: LIBXML_NONET);

		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		if($xml === FALSE or isset($xml->Cube->Cube) === FALSE) {
			return NULL;
		}

		$rows = [];

		foreach($xml->Cube->Cube as $day) {

			$date = (string)$day['time'];

			foreach($day->Cube as $rate) {

				$rows[] = [
					'currency' => (string)$rate['currency'],
					'date' => $date,
					'rate' => (string)$rate['rate'],
				];

			}

		}

		return ($rows === []) ? NULL : $rows;

	}

	/**
	 * Chaque ligne passe par `build()`. Un couple devise et jour déjà en base est compté, et signalé
	 * quand le taux reçu diffère, sans jamais être réécrit.
	 */
	public static function save(array $rows, array &$report): void {

		// Par paquets de 1 000 taux, l'historique en comptant plus de 220 000
		foreach(array_chunk($rows, 1000) as $rowsChunk) {

			$rates = [];

			$cExchangeRate = ExchangeRate::model()
				->select(['currency', 'date', 'rate'])
				// L'index (currency, date) ne sert que si la devise filtre aussi : une liste de jours seule parcourt la table
				->whereCurrency('IN', array_values(array_unique(array_column($rowsChunk, 'currency'))))
				->whereDate('IN', array_values(array_unique(array_column($rowsChunk, 'date'))))
				->getCollection();

			foreach($cExchangeRate as $eExchangeRate) {
				$rates[$eExchangeRate['date']][$eExchangeRate['currency']] = $eExchangeRate['rate'];
			}

			foreach($rowsChunk as $row) {

				$fw = new \FailWatch();

				$eExchangeRate = new ExchangeRate();
				$eExchangeRate->build(self::getPropertiesCreate(), $row);

				// Une ligne refusée n'arrête pas les autres : elle est rendue avec son refus, et le passage continue
				if($fw->ok() === FALSE) {
					$report['refused'][] = $row + ['fail' => $fw->getLast()];
					continue;
				}

				$rateExisting = $rates[$eExchangeRate['date']][$eExchangeRate['currency']] ?? NULL;

				if($rateExisting === NULL) {

					self::create($eExchangeRate);

					$rates[$eExchangeRate['date']][$eExchangeRate['currency']] = $eExchangeRate['rate'];
					$report['created']++;

				} else if(round($rateExisting, 6) === round($eExchangeRate['rate'], 6)) {
					$report['existing']++;
				} else {
					$report['conflicts'][] = $row + ['stored' => $rateExisting];
				}

			}

		}

	}

	/**
	 * Un jour ouvré manque entre le dernier jour enregistré avant `$date` et `$date`, lu sur une devise
	 * publiée chaque jour ouvré. Un jour férié TARGET compte comme un manque : le rattrapage qu'il
	 * déclenche ne trouve rien à ajouter.
	 */
	public static function hasGap(string $date, string $currency = CompanySetting::EXCHANGE_RATE_REFERENCE_CURRENCY): bool {

		$eExchangeRate = ExchangeRate::model()
			->select('date')
			->whereCurrency($currency)
			->whereDate('<', $date)
			->sort(['date' => SORT_DESC])
			->get();

		if($eExchangeRate->empty()) {
			return TRUE;
		}

		for($day = date('Y-m-d', strtotime($eExchangeRate['date'].' + 1 day')); $day < $date; $day = date('Y-m-d', strtotime($day.' + 1 day'))) {

			if((int)date('N', strtotime($day)) <= 5) {
				return TRUE;
			}

		}

		return FALSE;

	}

}
?>
