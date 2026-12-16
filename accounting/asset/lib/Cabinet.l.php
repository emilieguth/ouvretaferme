<?php
namespace asset;

/**
 * Le tableau d'immobilisations d'un cabinet comptable, confronté au FEC et au plan d'amortissement de
 * OTF. Lu par le script `asset/configure/import`, que lance l'équipe sur un JSON relevé.
 *
 * Rien n'y est écrit : une fiche construite ici sert à refaire une ligne, jamais à l'enregistrer.
 * L'enregistrement est dans CabinetImportLib.
 */
class CabinetLib {

	/**
	 * Les paliers d'une ligne refaite : exacte à deux centimes, arrondie sous un euro, en écart au-delà.
	 * Un cabinet qui calcule le cumul d'un trait, là où OTF arrondit chaque annuité, s'écarte de
	 * quelques centimes par exercice écoulé : mesuré sur une structure, 97 cumuls de début sur 106 à moins
	 * d'un centième d'annuité, médiane 0,53 €.
	 */
	const EXACT = 0.02;
	const ROUNDED = 1.0;

	// L'issue d'une ligne refaite par recompute()
	const RECOMPUTED = 'recomputed';
	const REFUSED = 'refused';
	const WITHOUT = 'without';
	const FAILED = 'failed';

	public static function normalizeClass(string $account): string {
		return AssetLib::normalizeAmortizationClass(preg_replace('/[^0-9]/', '', $account));
	}

	/**
	 * Lit le FEC et rend, par classe d'immobilisation, DEUX jeux de soldes :
	 *
	 *   opening  les à-nouveaux seuls, soit la situation à l'ouverture de l'exercice ;
	 *   closing  toutes les lignes, soit la situation à sa clôture.
	 *
	 * Les deux sont nécessaires parce que le tableau du cabinet ne porte pas toujours sur le
	 * même exercice que le FEC. Sur un premier exercice, les à-nouveaux ne contiennent aucune
	 * immobilisation et tout est dans les mouvements : ne regarder que l'ouverture ferait
	 * conclure à un écart total alors que le dossier est juste (cas mesuré sur une structure, dont le
	 * bilan d'ouverture 2025 ne porte que banque, stocks et capital).
	 *
	 * Le repérage de l'à-nouveau est délégué à ImportLib::isANouveau(), qui connaît les codes
	 * de journal habituels et se rabat sur le libellé. Coder 'AN' en dur ne marcherait pas :
	 * la même structure numérote ses journaux et nomme le sien « BILAN DEBUT ».
	 */
	public static function readFec(string $content, string $firstDay): array {

		$delimiter = \financialYear\ImportLib::extractDelimiter($content);

		if($delimiter === NULL) {
			throw new \Exception('Délimiteur du FEC indéterminable');
		}

		$opening = ['brut' => [], 'amortization' => []];
		$closing = ['brut' => [], 'amortization' => []];
		$acquisitions = [];
		$vatEntries = [];
		$openingLines = 0;

		$assetClass = (string)\account\AccountSetting::ASSET_GENERAL_CLASS;
		$amortizationClass = (string)\account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS;
		$vatAssetClass = (string)\account\AccountSetting::VAT_ASSET_CLASS;

		foreach(\financialYear\ImportLib::extractLines($content, $delimiter) as $cols) {

			$account = $cols[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL];
			$debit = $cols[\preaccounting\FecLib::FEC_COLUMN_DEBIT];
			$credit = $cols[\preaccounting\FecLib::FEC_COLUMN_CREDIT];
			$isOpening = \financialYear\ImportLib::isANouveau($cols, $firstDay);

			$isAsset = (str_starts_with($account, $assetClass) and str_starts_with($account, $amortizationClass) === FALSE);
			$isAmortization = str_starts_with($account, $amortizationClass);

			if($isAsset or $isAmortization) {

				$class = self::normalizeClass($account);
				$key = $isAsset ? 'brut' : 'amortization';

				// Une immobilisation est débitrice, son amortissement créditeur : le sens
				// s'inverse pour que les deux se lisent en positif.
				$movement = $isAsset ? ($debit - $credit) : ($credit - $debit);

				$closing[$key][$class] = round(($closing[$key][$class] ?? 0) + $movement, 2);

				if($isOpening) {
					$opening[$key][$class] = round(($opening[$key][$class] ?? 0) + $movement, 2);
				}

			}

			if($isOpening) {
				$openingLines++;
				continue;
			}

			$entry = $cols[\preaccounting\FecLib::FEC_COLUMN_JOURNAL_CODE].'/'.$cols[\preaccounting\FecLib::FEC_COLUMN_NUMBER];

			// Acquisitions de l'exercice : elles seules portent l'information de TVA déductible,
			// que le tableau d'amortissement n'a nulle part.
			if($isAsset and $debit > 0) {
				$acquisitions[] = [
					'entry' => $entry,
					'account' => $account,
					'date' => $cols[\preaccounting\FecLib::FEC_COLUMN_DATE],
					'label' => $cols[\preaccounting\FecLib::FEC_COLUMN_DESCRIPTION],
					'amount' => $debit,
				];
			}

			if(str_starts_with($account, $vatAssetClass) and $debit > 0) {
				$vatEntries[$entry] = TRUE;
			}

		}

		foreach(['brut', 'amortization'] as $key) {
			ksort($opening[$key]);
			ksort($closing[$key]);
		}

		return ['opening' => $opening, 'closing' => $closing, 'acquisitions' => $acquisitions, 'vat' => $vatEntries, 'openingLines' => $openingLines];

	}

	/**
	 * Construit une fiche, sans l'écrire, depuis une ligne du JSON, par build() comme à l'écran.
	 * Rend la fiche, ou NULL et la raison du refus : un compte que le plan ne résout pas, ou les
	 * fails de build().
	 *
	 * Le compte du cabinet n'est pas forcément dans le plan : 21546000 « MATERIEL DE CHAI » et
	 * 23100001 « IMMO CHAMBRE CHAUDE » n'y figurent pas. Le réduire par simple normalisation
	 * donnerait accountNumber = 21546 ou 23100001, qui ne désignent aucun compte : les écrans
	 * d'immobilisation lisent alors la description d'un compte vide. ImportLib::findAccount()
	 * remonte la hiérarchie jusqu'à un compte réel, exactement comme l'import du FEC, qui résout
	 * ces deux-là en 2154 et 231.
	 *
	 * ⚠️ build() lit Structure::getConnected()['eFinancialYear'] (livre des recettes ou non) :
	 * l'appelant pose l'exercice sur la structure connectée avant. `$origin` dit aux étapes de la
	 * fiche pour quoi elle se construit (`recompute()`).
	 */
	public static function buildAsset(array $asset, \Collection $cAccountPlan, ?string $origin = NULL): array {

		$accountLabel = \account\AccountLabelLib::pad(preg_replace('/[^0-9]/', '', (string)($asset['account'] ?? '')));
		$duration = (int)($asset['duration'] ?? 0);

		$accountNumber = \financialYear\ImportLib::findAccount(
			$cAccountPlan,
			$accountLabel,
			(string)($asset['accountLabel'] ?? ''),
			new \Collection()
		);

		// findAccount() s'arrête à trois caractères, l'import d'une reprise à deux
		// (RepriseLib::import()) : sans le même dernier cran, une fiche refuserait le compte
		// sur lequel le FEC a écrit ses à-nouveaux (chez une structure, 26300000 et 26400000, rangés en 26).
		if($accountNumber === NULL) {

			$class = mb_substr($accountLabel, 0, 2);
			$eAccount = $cAccountPlan->find(fn($e) => $e['class'] === $class, limit: 1, default: new \account\Account());

			if($eAccount->notEmpty() and \account\AccountLabelLib::isFromClass($accountLabel, $eAccount['class'])) {
				$accountNumber = $eAccount['class'];
			}

		}

		if($accountNumber === NULL) {
			return [NULL, ['compte '.$accountLabel.' introuvable dans le plan de l\'exercice']];
		}

		$input = [
			'description' => $asset['description'] ?? NULL,
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'value' => (float)($asset['value'] ?? 0),
			'residualValue' => (float)($asset['residualValue'] ?? 0),
			'acquisitionDate' => $asset['date'] ?? NULL,
			'startDate' => $asset['startDate'] ?? $asset['date'] ?? NULL,
			'economicMode' => mb_strtolower((string)($asset['economicMode'] ?? '')),
			'fiscalMode' => mb_strtolower((string)($asset['fiscalMode'] ?? '')),
			'economicDuration' => (int)($asset['economicDuration'] ?? $duration),
			'fiscalDuration' => (int)($asset['fiscalDuration'] ?? $duration),
			'economicAmortization' => (float)($asset['economicEnd'] ?? 0),
			'acquisitionVat' => $asset['acquisitionVat'] ?? NULL,
			'resumeDate' => $asset['resumeDate'] ?? NULL,
		];

		// build() refuse une chaîne vide sur une colonne non nullable : ce qui n'a pas de
		// valeur légitime sort du lot avant l'appel, il ne se force pas à zéro.
		$input = array_filter($input, fn($value) => ($value !== NULL and $value !== ''));

		$eAsset = new Asset();

		$fw = new \FailWatch();

		$eAsset->build(AssetLib::getPropertiesCreate(), $input, new \PropertyList(origin: $origin));

		try {
			$fw->validate();
		} catch(\FailAction) {

			// get() rend [package, nom du fail, arguments, wrapper]. Le nom brut suffit ici :
			// le message traduit relève de la présentation, qu'un Lib n'a pas à produire.
			return [NULL, array_map(fn($fail) => $fail[0].'\\'.$fail[1], $fw->get())];

		}

		return [$eAsset, []];

	}

	/**
	 * Refait la dotation de l'exercice du tableau et le cumul à son ouverture pour une ligne du JSON.
	 *
	 * Les sommes par compte ne voient pas deux biens d'un même compte qui ont échangé une date, une
	 * durée ou un mode : le total reste juste. La dotation de la ligne, elle, ne se retrouve qu'avec
	 * les trois valeurs du bien. Le plan est celui que la clôture appliquera, calculé sur une fiche
	 * construite par build() comme à l'import, mais jamais écrite, et ramenée à un bien sans
	 * historique : ni reprise, ni révision, ni amortissement déjà passé dans OTF.
	 *
	 * AmortizationLib découpe le plan sur les exercices de la structure et n'extrapole qu'à partir
	 * d'un premier : l'appelant ne l'appelle que sur une structure qui a sa comptabilité et un exercice.
	 *
	 * @return array{status: string, amortization: ?float, start: ?float}
	 */
	public static function recompute(array $asset, \Collection $cAccountPlan, string $periodStart, string $periodEnd): array {

		// Le cumul et la date de reprise ne se construisent pas : la fiche est refaite sans historique, et
		// build() refuse un cumul sans reprise (economicAmortization.unresumed) comme une reprise
		// postérieure à la mise en service, deux refus qui ne disent rien de la ligne à refaire.
		unset($asset['economicEnd'], $asset['resumeDate']);

		// Sans reprise, une mise en service dans un exercice repris clos refuserait la ligne (`Asset::startDate.closed`) :
		// l'origine `recompute` saute ce refus, qui protège une fiche écrite et non un plan refait
		[$eAsset] = self::buildAsset($asset, $cAccountPlan, 'recompute');

		if($eAsset === NULL) {
			return ['status' => self::REFUSED, 'amortization' => NULL, 'start' => NULL];
		}

		if($eAsset->isAmortizable() === FALSE or $eAsset['economicMode'] === Asset::WITHOUT) {
			return ['status' => self::WITHOUT, 'amortization' => NULL, 'start' => NULL];
		}

		$eAsset['resumeDate'] = NULL;
		$eAsset['endedDate'] = NULL;
		$eAsset['economicAmortization'] = 0.0;
		$eAsset['excessAmortization'] = 0.0;
		$eAsset['excessRecovery'] = 0.0;
		$eAsset['isExcess'] = FALSE;
		$eAsset['cAmortization'] = new \Collection();
		$eAsset['cRevision'] = new \Collection();

		try {

			$amortization = 0.0;

			foreach(AmortizationLib::computeTheoricTable($eAsset) as $period) {
				if($period['financialYear']['startDate'] >= $periodStart and $period['financialYear']['endDate'] <= $periodEnd) {
					$amortization = round($amortization + $period['amortizationValue'], 2);
				}
			}

			$start = AmortizationLib::getTheoreticalAmortizationBefore($eAsset, $periodStart);

		} catch(\Exception) {
			return ['status' => self::FAILED, 'amortization' => NULL, 'start' => NULL];
		}

		return ['status' => self::RECOMPUTED, 'amortization' => $amortization, 'start' => (float)$start];

	}

	/**
	 * L'écart le plus grand entre la ligne imprimée et la ligne refaite, dotation ou cumul de début.
	 */
	public static function getGap(array $asset, array $recomputed): float {

		$gapAmortization = round($recomputed['amortization'] - (float)$asset['printedAmortization'], 2);
		$gapStart = (($asset['printedStart'] ?? NULL) !== NULL) ? round($recomputed['start'] - (float)$asset['printedStart'], 2) : 0.0;

		return max(abs($gapAmortization), abs($gapStart));

	}

}
?>
