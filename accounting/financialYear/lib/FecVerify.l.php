<?php
namespace financialYear;

/**
 * Contrôle d'une comptabilité reprise depuis les FEC d'un cabinet.
 *
 * Le pendant de RepriseLib : celui-ci écrit, celui-là vérifie. Il ne demande aucun fichier — les FEC
 * sont relus depuis `financialYearImport.content`, où l'import les conserve intégralement. Comparer
 * la base à ce qu'elle dit avoir importé ferme la boucle sans dépendre d'un dossier qui aura bougé.
 *
 * Onze sections de contrôles, chacun rendant OK ou l'écart mesuré. Ils ne se recouvrent pas : un
 * import peut être fidèle au fichier et pourtant incohérent avec le plan comptable de OTF, ou
 * équilibré par exercice et déséquilibré écriture par écriture.
 *
 * Les contrôles se rendent structurés, une section par thème et un contrôle par ligne
 * (`label`, `ok`, `detail`, `lines` pour le détail des écarts), et non imprimés : le script
 * financialYear/configure/verifyFec en est un rendu en texte, un écran peut en être un autre.
 */
class FecVerifyLib {

	const SECTIONS = [
		'balance' => '1. Équilibre des exercices',
		'entries' => '2. Équilibre écriture par écriture',
		'fidelity' => '3. Fidélité au fichier importé, compte par compte',
		'opening' => '4. Reconnaissance des à-nouveaux',
		'continuity' => '5. Continuité d\'un exercice au suivant',
		'plan' => '6. Cohérence avec le plan comptable',
		'journal' => '7. Journaux',
		'asset' => '8. Registre des immobilisations',
		'vat' => '9. Règles de TVA',
		'waiting' => '10. Comptes d\'attente à la clôture',
		'columns' => '11. Colonnes du FEC absentes en base',
	];

	/**
	 * Ce que la page « Finir la reprise » ne montre pas : une lettre, un compte auxiliaire, une devise ou un mode de
	 * règlement que l'import n'a pas gardés n'y ont aucun geste, et un point à corriger sans geste ne se lèverait
	 * jamais. La structure en lit le compte dans le résultat de l'import (ImportLib::getLastDone()).
	 */
	const SECTIONS_FINISH_EXCLUDED = ['columns'];

	/**
	 * Tous les contrôles, sur les exercices de la structure connectée, ou sur ceux qui se clôturent une année donnée (le millésime).
	 *
	 * Chaque section terminée passe aussi par $done, dans l'ordre : une section qui lève emporte le
	 * rendu, mais ce qui a déjà tourné doit rester lisible, c'est souvent ce qui explique l'échec
	 * (une reprise sans fiche faisait lever le registre après sept sections justes).
	 *
	 * @return array<string, array{title: string, note: ?string, checks: list<array{code: string, values: array, label: string, ok: bool, detail: string, lines: list<string>}>}>
	 */
	public static function verify(\structure\Structure $eStructure, ?string $year = NULL, ?\Closure $done = NULL): array {

		$cFinancialYear = FinancialYearLib::getAll()->sort(['startDate' => SORT_ASC]);

		if($year !== NULL) {
			$cFinancialYear = $cFinancialYear->find(fn($e) => str_starts_with($e['endDate'], $year));
		}

		return self::run($eStructure, $cFinancialYear, $year !== NULL, $done, array_keys(self::SECTIONS));

	}

	/**
	 * Les contrôles d'un seul exercice, pour la page « Finir la reprise ». L'exercice vient de l'élément et non
	 * d'un millésime : deux exercices peuvent se clôturer la même année civile.
	 */
	public static function verifyFinancialYear(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$cFinancialYear = FinancialYearLib::getAll()->find(fn($e) => $e->is($eFinancialYear));

		return self::run($eStructure, $cFinancialYear, TRUE, NULL, array_diff(array_keys(self::SECTIONS), self::SECTIONS_FINISH_EXCLUDED));

	}

	/**
	 * @param bool $bounded la continuité ne lit que les couples d'exercices qui touchent ceux de $cFinancialYear
	 * @param list<string> $keys les sections à jouer, dans l'ordre de SECTIONS
	 */
	private static function run(\structure\Structure $eStructure, \Collection $cFinancialYear, bool $bounded, ?\Closure $done, array $keys): array {

		$sections = [];

		foreach($keys as $key) {

			$section = [
				'title' => self::SECTIONS[$key],
				'note' => NULL,
				'checks' => [],
			];

			match($key) {
				'balance' => self::verifyBalance($cFinancialYear, $section),
				'entries' => self::verifyEntries($cFinancialYear, $section),
				'fidelity' => self::verifyFidelity($cFinancialYear, $section),
				'opening' => self::verifyOpening($cFinancialYear, $section),
				'continuity' => self::verifyContinuity($bounded ? $cFinancialYear : NULL, $section),
				'plan' => self::verifyPlan($eStructure, $cFinancialYear, $section),
				'journal' => self::verifyJournal($cFinancialYear, $section),
				'asset' => self::verifyAsset($cFinancialYear, $section),
				'vat' => self::verifyVatRule($cFinancialYear, $section),
				'waiting' => self::verifyWaitingAccount($cFinancialYear, $section),
				'columns' => self::verifyColumns($cFinancialYear, $section),
			};

			$sections[$key] = $section;

			if($done !== NULL) {
				$done($section);
			}

		}

		return $sections;

	}

	/**
	 * Un contrôle qui ne trouve rien ne prouve rien tant qu'on ignore s'il sait trouver. Chaque
	 * comparaison est donc éprouvée sur une divergence fabriquée, dont on connaît la réponse, en
	 * mémoire : rien n'est lu ni écrit en base.
	 *
	 * @return list<array{label: string, ok: bool, detail: string, lines: list<string>}>
	 */
	public static function prove(): array {

		$checks = [];

		$reference = ['70110000' => 1250.00, '44571000' => -68.75, '51200000' => -1181.25];

		$checks[] = self::check('prove', [], 'comparaison de deux jeux identiques', self::compare($reference, $reference) === []);

		$altered = $reference;
		$altered['70110000'] = 1250.01;
		$gaps = self::compare($reference, $altered);
		$checks[] = self::check('prove', [], 'écart d\'un centime détecté', (count($gaps) === 1 and isset($gaps['70110000'])), '1 compte remonté');

		$altered = $reference;
		unset($altered['44571000']);
		$gaps = self::compare($reference, $altered);
		$checks[] = self::check('prove', [], 'compte manquant détecté', (count($gaps) === 1 and isset($gaps['44571000'])), '1 compte remonté');

		$altered = $reference + ['60110000' => 42.00];
		$gaps = self::compare($reference, $altered);
		$checks[] = self::check('prove', [], 'compte en trop détecté', (count($gaps) === 1 and isset($gaps['60110000'])), '1 compte remonté');

		$altered = $reference;
		$altered['70110000'] = 1250.004;
		$checks[] = self::check('prove', [], 'sous le demi-centime, rien remonté', self::compare($reference, $altered) === [], 'tolérance d\'arrondi');

		$file = ['lettering' => 94, 'thirdParty' => 12, 'currency' => 0, 'paymentMethod' => 30];
		$checks[] = self::check('prove', [], 'lettres absentes en base détectées', self::compareColumns($file, ['lettering' => 0, 'thirdParty' => 12, 'currency' => 0, 'paymentMethod' => 30]) === ['lettering' => [94, 0]], '1 colonne remontée');
		$checks[] = self::check('prove', [], 'tiers en base au-delà, rien remonté', self::compareColumns($file, ['lettering' => 94, 'thirdParty' => 40, 'currency' => 0, 'paymentMethod' => 30]) === [], 'tiers posés par libellé');

		return $checks;

	}

	/**
	 * Les contrôles d'un rendu de verify(), à plat.
	 */
	public static function getChecks(array $sections): array {

		$checks = [];

		foreach($sections as $section) {
			array_push($checks, ...$section['checks']);
		}

		return $checks;

	}

	/**
	 * @param string $code ce que le contrôle vérifie, qu'un écran traduit avec $values
	 * @param array $values les valeurs brutes du contrôle : un écran compose sa phrase sans relire $detail, écrit pour le script
	 */
	private static function check(string $code, array $values, string $label, bool $ok, string $detail = '', array $lines = []): array {

		return [
			'code' => $code,
			'values' => $values,
			'label' => $label,
			'ok' => $ok,
			'detail' => $detail,
			'lines' => $lines,
		];

	}

	private static function money(?float $value): string {
		return number_format((float)$value, 2, ',', ' ');
	}

	/**
	 * Le solde de chaque compte d'un FEC, tel que le fichier le porte, borné à l'exercice.
	 *
	 * On relit le fichier avec les mêmes outils que l'import — extractDelimiter(),
	 * extractLineElements() — plutôt qu'un découpage maison : un contrôle qui lit autrement que le
	 * code contrôlé mesure l'écart entre deux lecteurs, pas la fidélité de l'import.
	 *
	 * @return array{0: array<string,float>, 1: int} soldes par compte, et nombre de lignes retenues
	 */
	private static function readImport(Import $eImport, FinancialYear $eFinancialYear): array {

		$lines = ImportLib::getContentLines($eImport['content']);
		$header = array_shift($lines);
		$delimiter = ImportLib::extractDelimiter($eImport['content']);
		$headerCols = explode($delimiter, $header);
		$headerModel = ImportLib::extractModel($headerCols);

		$balances = [];
		$count = 0;

		foreach($lines as $line) {

			$cols = ImportLib::extractLineElements($delimiter, $line, $headerCols, $headerModel);

			$date = \preaccounting\FecLib::toDate($cols[\preaccounting\FecLib::FEC_COLUMN_DATE]);

			// L'import écarte les lignes hors bornes sans rien dire : le contrôle doit écarter les
			// mêmes, sinon il reproche à la base une ligne qu'elle avait raison de ne pas prendre.
			if(FinancialYearLib::isDateInFinancialYear($date, $eFinancialYear) === FALSE) {
				continue;
			}

			// Un compte de tiers porte le code auxiliaire que l'import a composé avec le collectif
			// (4010000 + ABCONS → 401ABCON). Un import antérieur à cette composition n'a pas de
			// règle de tiers, et ses lignes sont restées sur leur compte.
			[, , , , $compteNum, , $compAuxNum] = $cols;
			$account = ImportLib::getThirdPartyAccountNumber($eImport['rules']['tiers'] ?? [], $compteNum, $compAuxNum) ?? $compteNum;
			$debit = (float)str_replace(',', '.', $cols[\preaccounting\FecLib::FEC_COLUMN_DEBIT]);
			$credit = (float)str_replace(',', '.', $cols[\preaccounting\FecLib::FEC_COLUMN_CREDIT]);

			$balances[$account] = round(($balances[$account] ?? 0) + $debit - $credit, 2);
			$count++;

		}

		return [$balances, $count];

	}

	/**
	 * Le solde de chaque compte d'un exercice en base, restreint aux écritures venues d'un import
	 * FEC — celles dont le hash porte la lettre d'import. Les écritures saisies dans OTF à côté de
	 * la reprise ne sont pas la matière du contrôle et fausseraient toute comparaison.
	 *
	 * @return array{0: array<string,float>, 1: int}
	 */
	private static function readFinancialYear(FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
			->getCollection();

		$balances = [];

		foreach($cOperation as $eOperation) {

			$signed = ($eOperation['type'] === \journal\Operation::DEBIT) ? (float)$eOperation['amount'] : -(float)$eOperation['amount'];
			$balances[$eOperation['accountLabel']] = round(($balances[$eOperation['accountLabel']] ?? 0) + $signed, 2);

		}

		return [$balances, $cOperation->count()];

	}

	/**
	 * Les comptes qui divergent entre deux jeux de soldes, au centime près.
	 *
	 * @return array<string,array{0: float, 1: float}>
	 */
	private static function compare(array $left, array $right): array {

		$gaps = [];

		foreach(array_unique(array_merge(array_keys($left), array_keys($right))) as $account) {

			$a = round($left[$account] ?? 0, 2);
			$b = round($right[$account] ?? 0, 2);

			if(abs($a - $b) > 0.005) {
				$gaps[$account] = [$a, $b];
			}

		}

		return $gaps;

	}

	private static function verifyBalance(\Collection $cFinancialYear, array &$section): void {

		foreach($cFinancialYear as $eFinancialYear) {

			$eOperationTotal = \journal\Operation::model()
				->select([
					'debit' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
					'credit' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
				])
				->whereFinancialYear($eFinancialYear)
				->get();

			$gap = round((float)$eOperationTotal['debit'] - (float)$eOperationTotal['credit'], 2);

			$section['checks'][] = self::check('balance', ['eFinancialYear' => $eFinancialYear, 'debit' => (float)$eOperationTotal['debit'], 'credit' => (float)$eOperationTotal['credit']], substr($eFinancialYear['endDate'], 0, 4).' débit = crédit', $gap === 0.0, self::money($eOperationTotal['debit']).($gap === 0.0 ? '' : ' contre '.self::money($eOperationTotal['credit'])));

		}

	}

	private static function verifyEntries(\Collection $cFinancialYear, array &$section): void {

		foreach($cFinancialYear as $eFinancialYear) {

			$cOperationUnbalanced = \journal\Operation::model()
				->select([
					'hash',
					'gap' => new \Sql('ROUND(SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount)), 2)', 'float'),
				])
				->whereFinancialYear($eFinancialYear)
				->group('hash')
				->having(new \Sql('ABS(gap) > 0.005'))
				->getCollection();

			$section['checks'][] = self::check('entries', ['eFinancialYear' => $eFinancialYear, 'entries' => $cOperationUnbalanced->count()], substr($eFinancialYear['endDate'], 0, 4).' écritures déséquilibrées', $cOperationUnbalanced->empty(), $cOperationUnbalanced->empty() ? '' : $cOperationUnbalanced->count().' écriture(s)');

		}

	}

	private static function verifyFidelity(\Collection $cFinancialYear, array &$section): void {

		foreach($cFinancialYear as $eFinancialYear) {

			$cImport = ImportLib::getByFinancialYear($eFinancialYear)
				->find(fn($e) => $e['status'] === Import::DONE);

			if($cImport->empty()) {
				continue;
			}

			// Plusieurs imports peuvent couvrir un même exercice : leurs soldes s'additionnent avant
			// d'être confrontés à la base, qui ne sait pas de quel fichier vient chaque écriture.
			$fileBalances = [];
			$fileCount = 0;

			foreach($cImport as $eImport) {

				[$balances, $count] = self::readImport($eImport, $eFinancialYear);

				foreach($balances as $account => $amount) {
					$fileBalances[$account] = round(($fileBalances[$account] ?? 0) + $amount, 2);
				}

				$fileCount += $count;

			}

			[$baseBalances, $baseCount] = self::readFinancialYear($eFinancialYear);

			$gaps = self::compare($fileBalances, $baseBalances);
			$year = substr($eFinancialYear['endDate'], 0, 4);

			$lines = [];

			foreach($gaps as $account => [$file, $base]) {
				$lines[] = $account.' fichier '.self::money($file).' / base '.self::money($base);
			}

			$section['checks'][] = self::check('fidelityBalances', ['eFinancialYear' => $eFinancialYear, 'accounts' => count($fileBalances), 'gaps' => $gaps], $year.' soldes par compte', $gaps === [], count($fileBalances).' compte(s)'.($gaps === [] ? '' : ', '.count($gaps).' en écart'), $lines);
			$section['checks'][] = self::check('fidelityLines', ['eFinancialYear' => $eFinancialYear, 'file' => $fileCount, 'base' => $baseCount], $year.' nombre de lignes', $fileCount === $baseCount, $fileCount.' au fichier'.($fileCount === $baseCount ? '' : ', '.$baseCount.' en base'));

		}

	}

	private static function verifyOpening(\Collection $cFinancialYear, array &$section): void {

		foreach($cFinancialYear as $eFinancialYear) {

			$eOperationOpening = \journal\Operation::model()
				->select([
					'count' => new \Sql('COUNT(*)', 'int'),
					'debit' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
					'credit' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
				])
				->whereFinancialYear($eFinancialYear)
				// Un bilan d'ouverture écrit par le produit ne s'équilibre qu'avec son écriture de
				// résultat et ses extournes, qui portent la lettre du groupe sans isOpening
				// (cf. OpeningLib::getResultOperation()) ; un FEC pose isOpening sur tout son journal
				// de report.
				->where('isOpening = 1 OR hash LIKE "%'.\journal\JournalSetting::HASH_LETTER_RETAINED.'"')
				->get();

			$year = substr($eFinancialYear['endDate'], 0, 4);

			if($eOperationOpening['count'] === 0) {
				$section['checks'][] = self::check('openingNone', ['eFinancialYear' => $eFinancialYear], $year.' pas d\'à-nouveau', $eFinancialYear['hasOpeningBalance'] === FALSE, $eFinancialYear['hasOpeningBalance'] ? 'hasOpeningBalance vrai sans écriture' : 'exercice sans reprise');
				continue;
			}

			$gap = round((float)$eOperationOpening['debit'] - (float)$eOperationOpening['credit'], 2);

			$section['checks'][] = self::check('openingBalanced', ['eFinancialYear' => $eFinancialYear, 'lines' => $eOperationOpening['count'], 'debit' => (float)$eOperationOpening['debit'], 'credit' => (float)$eOperationOpening['credit']], $year.' à-nouveaux équilibrés', $gap === 0.0, $eOperationOpening['count'].' ligne(s), '.self::money($eOperationOpening['debit']));
			$section['checks'][] = self::check('openingFlag', ['eFinancialYear' => $eFinancialYear], $year.' hasOpeningBalance posé', $eFinancialYear['hasOpeningBalance'] === TRUE);

		}

	}

	/**
	 * La clôture d'un exercice se retrouve à l'ouverture du suivant. Une continuité se lit entre deux
	 * exercices : bornée, elle lit les couples dont l'un des deux est contrôlé, celui qui le précède et celui
	 * qui le suit ; sans borne, tous les couples de la structure. Chaque couple relit toutes les lignes de
	 * l'exercice qui se clôt, et la page d'un exercice ne paie pas la relecture des autres.
	 *
	 * @param ?\Collection $cFinancialYearBound les exercices contrôlés, NULL pour tous
	 */
	private static function verifyContinuity(?\Collection $cFinancialYearBound, array &$section): void {

		$previous = NULL;

		foreach(FinancialYearLib::getAll()->sort(['startDate' => SORT_ASC]) as $eFinancialYear) {

			if($previous === NULL) {
				$previous = $eFinancialYear;
				continue;
			}

			if(
				$cFinancialYearBound !== NULL and
				$cFinancialYearBound->offsetExists($previous['id']) === FALSE and
				$cFinancialYearBound->offsetExists($eFinancialYear['id']) === FALSE
			) {
				$previous = $eFinancialYear;
				continue;
			}

			$cOperationClosing = \journal\Operation::model()
				->select(['accountLabel', 'amount', 'type'])
				->whereFinancialYear($previous)
				->getCollection();

			$closing = [];

			foreach($cOperationClosing as $eOperation) {

				// Seuls les comptes de bilan se reportent : les classes 6 et 7 se soldent dans le
				// résultat, qui apparaît à l'ouverture sur un compte que la clôture ne portait pas.
				if(in_array(mb_substr($eOperation['accountLabel'], 0, 1), ['1', '2', '3', '4', '5'], TRUE) === FALSE) {
					continue;
				}

				$signed = ($eOperation['type'] === \journal\Operation::DEBIT) ? (float)$eOperation['amount'] : -(float)$eOperation['amount'];
				$closing[$eOperation['accountLabel']] = round(($closing[$eOperation['accountLabel']] ?? 0) + $signed, 2);

			}

			$closing = array_filter($closing, fn($amount) => abs($amount) > 0.005);

			$cOperationOpening = \journal\Operation::model()
				->select(['accountLabel', 'amount', 'type'])
				->whereFinancialYear($eFinancialYear)
				->whereIsOpening(TRUE)
				->getCollection();

			$opening = [];

			foreach($cOperationOpening as $eOperation) {
				$signed = ($eOperation['type'] === \journal\Operation::DEBIT) ? (float)$eOperation['amount'] : -(float)$eOperation['amount'];
				$opening[$eOperation['accountLabel']] = round(($opening[$eOperation['accountLabel']] ?? 0) + $signed, 2);
			}

			if($opening === []) {
				$previous = $eFinancialYear;
				continue;
			}

			$gaps = self::compare($closing, $opening);

			// Le résultat de l'exercice écoulé est le seul poste attendu en écart : il n'existe pas à
			// la clôture et naît à l'ouverture. Tout autre compte qui décroche est une rupture.
			$resultAccounts = array_filter(array_keys($gaps), fn($account) => str_starts_with($account, '12'));
			$others = array_diff(array_keys($gaps), $resultAccounts);

			$label = substr($previous['endDate'], 0, 4).' → '.substr($eFinancialYear['endDate'], 0, 4);

			$lines = [];

			foreach($others as $account) {
				$lines[] = $account.' clôture '.self::money($gaps[$account][0]).' / à-nouveau '.self::money($gaps[$account][1]);
			}

			$section['checks'][] = self::check('continuity', ['eFinancialYearPrevious' => $previous, 'eFinancialYear' => $eFinancialYear, 'gaps' => array_intersect_key($gaps, array_flip($others)), 'resultAccounts' => array_values($resultAccounts)], $label.' report du bilan', $others === [], count($resultAccounts) > 0 ? 'résultat repris sur '.implode(', ', $resultAccounts) : '', $lines);

			$previous = $eFinancialYear;

		}

	}

	/**
	 * Tout compte d'écriture existe dans le plan de son exercice.
	 */
	private static function verifyPlan(\structure\Structure $eStructure, \Collection $cFinancialYear, array &$section): void {

		foreach($cFinancialYear as $eFinancialYear) {

			$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

			// Un couple de comptes se juge une fois, quel que soit le nombre de ses lignes
			$cOperation = \journal\Operation::model()
				->select(['accountNumber', 'accountLabel'])
				->whereFinancialYear($eFinancialYear)
				->group(['accountNumber', 'accountLabel'])
				->getCollection();

			$unknown = [];
			$inconsistent = [];

			foreach($cOperation as $eOperation) {

				$eAccount = $cAccount->find(fn($e) => $e['class'] === $eOperation['accountNumber'], limit: 1, default: new \account\Account());

				if($eAccount->empty()) {
					// `accountNumber` est nullable au schéma : une ligne sans compte est relevée sous la clé vide, que
					// PHP ne tire plus lui-même de NULL
					$unknown[(string)$eOperation['accountNumber']] = TRUE;
					continue;
				}

				// Le compte de rattachement doit rester dans la branche du compte du cabinet : c'est
				// le contrôle que treatImport() applique à l'écriture, rejoué sur ce qu'il a écrit.
				if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $eAccount['class']) === FALSE) {
					$inconsistent[$eOperation['accountLabel'].' → '.$eAccount['class']] = TRUE;
				}

			}

			$year = substr($eFinancialYear['endDate'], 0, 4);

			$section['checks'][] = self::check('planAccounts', ['eFinancialYear' => $eFinancialYear, 'accounts' => array_keys($unknown)], $year.' comptes présents au plan', $unknown === [], $unknown === [] ? $cAccount->count().' comptes au plan' : implode(', ', array_keys($unknown)));
			$section['checks'][] = self::check('planConsistent', ['eFinancialYear' => $eFinancialYear, 'accounts' => array_keys($inconsistent)], $year.' rattachements cohérents', $inconsistent === [], $inconsistent === [] ? '' : implode(', ', array_slice(array_keys($inconsistent), 0, 5)));

		}

	}

	/**
	 * Toute écriture porte un journal.
	 */
	private static function verifyJournal(\Collection $cFinancialYear, array &$section): void {

		$cJournalCode = \journal\JournalCodeLib::deferred();

		foreach($cFinancialYear as $eFinancialYear) {

			$nOrphan = \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->where('journalCode IS NULL')
				->count();

			$section['checks'][] = self::check('journalOrphan', ['eFinancialYear' => $eFinancialYear, 'lines' => $nOrphan], substr($eFinancialYear['endDate'], 0, 4).' écritures sans journal', $nOrphan === 0, $nOrphan === 0 ? $cJournalCode->count().' journaux' : $nOrphan.' écriture(s)');

		}

	}

	/**
	 * Le registre des immobilisations face aux à-nouveaux.
	 */
	private static function verifyAsset(\Collection $cFinancialYear, array &$section): void {

		// Le dernier exercice tout court peut n'être qu'une coquille ouverte d'avance : son journal ne
		// porte alors aucune immobilisation, et la comparaison reprocherait au registre d'exister.
		// C'est le dernier exercice REPRIS qui fait foi, celui où les à-nouveaux du cabinet arrivent.
		$cFinancialYearImported = $cFinancialYear
			->find(fn($e) => ImportLib::getByFinancialYear($e)->find(fn($eImport) => $eImport['status'] === Import::DONE)->notEmpty());

		// Collection::last() cherche en position count() - 1, soit -1 quand la collection est vide, et
		// lève au lieu de rendre NULL. Une structure sans aucun import terminé faisait donc échouer le
		// contrôle sur une exception, au lieu de le sauter : c'est l'état de toute structure vérifiée à
		// blanc avant sa reprise.
		if($cFinancialYearImported->empty()) {
			return;
		}

		$eFinancialYearLast = $cFinancialYearImported->last();

		// Encore faut-il que le registre ait été repris à l'ouverture de cet exercice-là. Une
		// acquisition ou une cession en cours d'exercice repris oblige à le caler sur la clôture,
		// aucune date ne satisfaisant alors le brut et le cumul à la fois : viser l'exercice repris
		// remonterait sa dotation entière comme un écart, alors que le registre est juste. Les
		// fiches disent elles-mêmes à quelle date elles ont été reprises, et c'est cette date qui
		// fait foi. Cas mesuré sur une structure dont l'exercice 2025 porte 6 acquisitions et 1 cession.
		$eFinancialYearRegister = $eFinancialYearLast;

		$cAssetResumed = \asset\Asset::model()
			->select(['id', 'resumeDate'])
			->where('resumeDate IS NOT NULL')
			->where('economicAmortization > 0')
			->getCollection();

		$resumeDates = array_unique($cAssetResumed->getColumn('resumeDate'));

		// Plusieurs dates de reprise ne désignent aucun exercice unique : on s'en tient alors au
		// dernier exercice repris, et la note de la section dit sur quoi la comparaison s'appuie.
		if(count($resumeDates) === 1) {

			$resumeDate = reset($resumeDates);

			$eFinancialYearResume = $cFinancialYear->find(
				fn($e) => $e['startDate'] === $resumeDate,
				limit: 1,
				default: new FinancialYear()
			);

			if($eFinancialYearResume->notEmpty()) {
				$eFinancialYearRegister = $eFinancialYearResume;
			}

		}

		$section['note'] = 'exercice de référence : '.substr($eFinancialYearRegister['endDate'], 0, 4);

		$cImport = ImportLib::getByFinancialYear($eFinancialYearRegister)
			->find(fn($e) => $e['status'] === Import::DONE);

		$openingByClass = [];

		if($cImport->notEmpty()) {

			// Le fichier du cabinet quand l'exercice de référence en a un : comparer le registre à
			// la source plutôt qu'à la base ferme la boucle d'un cran plus loin.
			$openingByClass = ImportLib::extractANouveauAmortizationByClass($cImport->first()['content'], $eFinancialYearRegister['startDate']);
			$openingSource = 'FEC';

		}

		// Un exercice ouvert par le produit n'a pas d'à-nouveau dans un fichier, même quand il en
		// reçoit un ensuite : un FEC provisoire importé dans l'exercice ouvert (cas mesuré sur
		// une structure dont le FEC 2025 ne porte que banque et OD) ne dit rien de l'ouverture. Ses
		// à-nouveaux sont ceux qu'openFinancialYear() a écrits, et c'est à eux que le cumul repris
		// doit répondre. Un FEC dont les à-nouveaux ne portent aucun amortissement mène au même
		// résultat par cette voie, ses à-nouveaux étant ceux de la base.
		if($openingByClass === []) {

			$openingSource = 'à-nouveaux';

			$cOperationOpening = \journal\Operation::model()
				->select(['id', 'accountLabel', 'amount', 'type'])
				->whereFinancialYear($eFinancialYearRegister)
				->whereIsOpening(TRUE)
				// Une subvention reprise porte son cumul au 139 et non au 28x : sans lui, toute fiche de
				// subvention remontait en écart face à un à-nouveau nul (cas mesuré sur une structure).
				->or(
					fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%'),
					fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS.'%'),
				)
				->getCollection();

			foreach($cOperationOpening as $eOperation) {

				$isCredit = ($eOperation['type'] === \journal\Operation::CREDIT);

				$amount = \asset\AssetLib::getResumeAmount(
					$eOperation['accountLabel'],
					$isCredit ? 0.0 : (float)$eOperation['amount'],
					$isCredit ? (float)$eOperation['amount'] : 0.0
				);

				$class = \asset\AssetLib::normalizeAmortizationClass($eOperation['accountLabel']);

				$openingByClass[$class] = round(($openingByClass[$class] ?? 0) + $amount, 2);

			}

		}

		$discrepancies = \asset\AssetLib::getResumeDiscrepancies($openingByClass);

		$lines = [];

		foreach($discrepancies as $class => $discrepancy) {
			$lines[] = $class.' registre '.self::money($discrepancy['register']).' / '.$openingSource.' '.self::money($discrepancy['fec']).', écart '.self::money($discrepancy['gap']);
		}

		$section['checks'][] = self::check('assetCumul', ['eFinancialYear' => $eFinancialYearRegister, 'gaps' => $discrepancies], 'cumul d\'amortissement repris', $discrepancies === [], $discrepancies === [] ? count($openingByClass).' classe(s)' : count($discrepancies).' classe(s) en écart', $lines);

		$brutDiscrepancies = \asset\AssetLib::getBrutDiscrepancies($eFinancialYearRegister, \asset\AssetLib::getAssetsByFinancialYear($eFinancialYearRegister));

		$lines = [];

		foreach($brutDiscrepancies as $class => $discrepancy) {
			$lines[] = $class.' '.json_encode($discrepancy);
		}

		$section['checks'][] = self::check('assetBrut', ['eFinancialYear' => $eFinancialYearRegister, 'gaps' => $brutDiscrepancies], 'valeurs brutes au bilan', $brutDiscrepancies === [], $brutDiscrepancies === [] ? '' : count($brutDiscrepancies).' classe(s) en écart', $lines);

	}

	/**
	 * Les colonnes du FEC qu'une écriture peut ne pas garder, comptées au fichier et en base, exercice par exercice :
	 * la lettre (`lettering`), le compte auxiliaire (`thirdParty`), le montant en devise, qu'aucune écriture ne porte,
	 * et le mode de règlement (`paymentMethod`). La base peut en porter plus que le fichier, un tiers posé par le
	 * libellé du cabinet (ImportLib::attachLabelThirdParties()) ou une lettre posée dans OTF : seul le manque remonte.
	 */
	private static function verifyColumns(\Collection $cFinancialYear, array &$section): void {

		$labels = [
			'lettering' => ['columnsLettering', 'lignes lettrées'],
			'thirdParty' => ['columnsThirdParty', 'lignes de compte auxiliaire'],
			'currency' => ['columnsCurrency', 'lignes en devise'],
			'paymentMethod' => ['columnsPaymentMethod', 'lignes avec mode de règlement'],
		];

		foreach($cFinancialYear as $eFinancialYear) {

			$cImport = ImportLib::getByFinancialYear($eFinancialYear)
				->find(fn($e) => $e['status'] === Import::DONE);

			if($cImport->empty()) {
				continue;
			}

			$file = array_fill_keys(array_keys($labels), 0);

			foreach($cImport as $eImport) {
				foreach(self::readColumns($eImport, $eFinancialYear) as $column => $count) {
					$file[$column] += $count;
				}
			}

			$eOperationCount = \journal\Operation::model()
				->select([
					'lettering' => new \Sql('SUM(lettering IS NOT NULL)', 'int'),
					'thirdParty' => new \Sql('SUM(thirdParty IS NOT NULL)', 'int'),
					'paymentMethod' => new \Sql('SUM(paymentMethod IS NOT NULL)', 'int'),
				])
				->whereFinancialYear($eFinancialYear)
				// Une pièce du FEC rattachée à une opération bancaire change de lettre de hash (OperationLib::replaceHash()),
				// en a, puis en w si on la dissocie, et garde ses colonnes : la colonne import la reconnaît encore, sauf
				// sur un import qui ne la posait pas, d'où la lettre a aussi.
				->where(new \Sql('(import IS NOT NULL OR SUBSTRING(hash, LENGTH(hash), 1) IN ("'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT.'", "'.\journal\JournalSetting::HASH_LETTER_ATTACH.'"))'))
				->get();

			$base = [
				'lettering' => (int)$eOperationCount['lettering'],
				'thirdParty' => (int)$eOperationCount['thirdParty'],
				'currency' => 0,
				'paymentMethod' => (int)$eOperationCount['paymentMethod'],
			];

			$gaps = self::compareColumns($file, $base);
			$year = substr($eFinancialYear['endDate'], 0, 4);

			foreach($labels as $column => [$code, $label]) {
				$section['checks'][] = self::check($code, ['eFinancialYear' => $eFinancialYear, 'file' => $file[$column], 'base' => $base[$column]], $year.' '.$label, isset($gaps[$column]) === FALSE, $file[$column].' au fichier, '.$base[$column].' en base');
			}

		}

	}

	/**
	 * Les colonnes dont la base porte moins de lignes que le fichier.
	 *
	 * @return array<string, array{0: int, 1: int}>
	 */
	private static function compareColumns(array $file, array $base): array {

		$gaps = [];

		foreach($file as $column => $count) {

			if($base[$column] < $count) {
				$gaps[$column] = [$count, $base[$column]];
			}

		}

		return $gaps;

	}

	/**
	 * Les lignes d'un FEC qui portent chaque colonne, parmi celles que l'import écrit : dans les bornes de l'exercice,
	 * et hors des à-nouveaux que la structure a choisi d'écarter (Import::SKIP).
	 *
	 * @return array{lettering: int, thirdParty: int, currency: int, paymentMethod: int}
	 */
	private static function readColumns(Import $eImport, FinancialYear $eFinancialYear): array {

		$lines = ImportLib::getContentLines($eImport['content']);
		$header = array_shift($lines);
		$delimiter = ImportLib::extractDelimiter($eImport['content']);
		$headerCols = explode($delimiter, $header);
		$headerModel = ImportLib::extractModel($headerCols);

		$counts = ['lettering' => 0, 'thirdParty' => 0, 'currency' => 0, 'paymentMethod' => 0];

		foreach($lines as $line) {

			$cols = ImportLib::extractLineElements($delimiter, $line, $headerCols, $headerModel);

			if(FinancialYearLib::isDateInFinancialYear(\preaccounting\FecLib::toDate($cols[\preaccounting\FecLib::FEC_COLUMN_DATE]), $eFinancialYear) === FALSE) {
				continue;
			}

			if($eImport['openingAction'] === Import::SKIP and ImportLib::isANouveau($cols, $eFinancialYear['startDate'])) {
				continue;
			}

			[, , , , , , $compAuxNum, , , , , , , $ecritureLet, , , $montantDevise, $IDDevise] = $cols;

			$counts['lettering'] += (int)($ecritureLet !== '');
			$counts['thirdParty'] += (int)($compAuxNum !== '');
			$counts['currency'] += (int)ImportLib::isForeignCurrency($montantDevise, $IDDevise);
			$counts['paymentMethod'] += (int)(ImportLib::extractPaymentMode($delimiter, $line, $headerCols, $headerModel) !== '');

		}

		return $counts;

	}

	/**
	 * Une ligne qui porte un taux de TVA sous une règle qui n'en applique pas (exonéré, hors champ, hors chiffre
	 * d'affaires). Le cas courant est le hors champ : le compte de TVA du cabinet a perdu son sens
	 * dans le plan de OTF (ImportLib::findAccount() l'a remonté au 445 nu), et l'écran refuse ensuite de modifier
	 * l'écriture. Les soldes restent justes, aucune autre section ne le voit.
	 */
	private static function verifyVatRule(\Collection $cFinancialYear, array &$section): void {

		foreach($cFinancialYear as $eFinancialYear) {

			$cOperation = \journal\Operation::model()
				->select([
					'accountLabel',
					'count' => new \Sql('COUNT(*)', 'int'),
				])
				->whereFinancialYear($eFinancialYear)
				->whereVatRate('>', 0)
				->whereVatRule('IN', [\journal\Operation::VAT_HC, \journal\Operation::VAT_0, \journal\Operation::VAT_HCA])
				->group('accountLabel')
				->getCollection(NULL, NULL, 'accountLabel');

			$lines = (int)$cOperation->sum('count');
			$accounts = $cOperation->makeArray(fn($eOperation) => $eOperation['count'], TRUE);

			$section['checks'][] = self::check('vatRule', ['eFinancialYear' => $eFinancialYear, 'lines' => $lines, 'accounts' => $accounts], substr($eFinancialYear['endDate'], 0, 4).' taux de TVA sous une règle sans TVA', $lines === 0, $lines === 0 ? '' : $lines.' ligne(s) sur '.implode(', ', array_keys($accounts)));

		}

	}

	/**
	 * Un compte d'attente non soldé sur un exercice clos. Les opérations portées aux subdivisions 471 à 473 « sont
	 * reclassées en fin d'exercice parmi les comptes figurant au modèle de bilan » (PCG, art. 1214-47) : un solde
	 * en reste contraire au texte une fois l'exercice clos, et seulement alors. L'exercice clos est figé, le
	 * reclassement s'écrit dans l'exercice suivant, où la clôture le refusera de nouveau. Le solde se lit par
	 * sous-compte, sur les comptes que la clôture refuse (OperationLib::getWaitingAccountValues()).
	 */
	private static function verifyWaitingAccount(\Collection $cFinancialYear, array &$section): void {

		foreach($cFinancialYear as $eFinancialYear) {

			if($eFinancialYear->isClosed() === FALSE) {
				continue;
			}

			$balances = [];

			foreach(\journal\OperationLib::getWaitingAccountValues($eFinancialYear) as $accountLabel => $eOperation) {
				$balances[$accountLabel] = round((float)$eOperation['total'], 2);
			}

			$lines = [];

			foreach($balances as $accountLabel => $balance) {
				$lines[] = $accountLabel.' solde '.self::money($balance);
			}

			$section['checks'][] = self::check('waitingAccount', ['eFinancialYear' => $eFinancialYear, 'accounts' => $balances], substr($eFinancialYear['endDate'], 0, 4).' comptes d\'attente soldés', $balances === [], $balances === [] ? '' : count($balances).' compte(s) non soldé(s)', $lines);

		}

	}

}
?>
