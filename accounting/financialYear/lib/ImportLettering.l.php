<?php
namespace financialYear;

/**
 * Repose les lettres des FEC importés quand l'engagement était fermé sur l'exercice : l'import jette
 * alors EcritureLet (ImportLib::writeImport(), qui ne joue LetteringLib::prepareFromFec() que sous
 * isAccrualEnabled()), et ne repasse jamais. Le fichier reste dans `financialYearImport.content`, et
 * ses lettres se reposent sur les écritures qu'il a écrites, par le même prepareFromFec(), fichier par
 * fichier dans l'ordre des imports, comme l'import les aurait posées.
 *
 * Une ligne du fichier se retrouve en base par ce que l'import recopie d'elle sans le transformer : sa
 * date, son sens, son montant, sa pièce, son libellé et son compte. Le hash ne sert pas, il est tiré au
 * hasard à l'import (ImportLib::getEntryKey()), ni le numéro, que renumber() peut changer, ni la colonne
 * `import`, vide sur une ligne importée avant elle. Une clé que portent autant de lignes du fichier que
 * d'écritures en base s'apparie dans l'ordre, celui du fichier et celui de l'insertion
 * (OperationLib::createCollection(), un seul insert). Ailleurs, une écriture supprimée, retouchée ou
 * saisie à l'identique depuis, la clé ne désigne plus sûrement une écriture, et le groupe entier est
 * laissé sans lettre.
 *
 * Un groupe dont une écriture porte déjà une lettre n'est pas touché : un lettrage posé depuis, par
 * l'utilisateur ou l'ouverture (LetteringLib::letterOpening()), constate un solde qu'on ne refait pas.
 * C'est aussi ce qui rend la reprise rejouable. Un exercice clos reçoit ses lettres comme un exercice
 * ouvert, alors qu'il refuse le lettrage manuel (acceptAccountingWrite() dans LetteringLib::letter() et
 * unletter()) : la lettre reprise n'est pas un rapprochement décidé après coup, c'est celle que le
 * cabinet a posée dans le fichier de cet exercice, et que l'import aurait recopiée avec l'écriture.
 * Le lettrage ne change ni compte, ni montant, ni date d'une écriture.
 */
class ImportLetteringLib {

	const ABSENT = 'absent';
	const LETTERED = 'lettered';

	/**
	 * Ce que la reprise ferait sur l'exercice, sans rien écrire.
	 *
	 * @return array{accepted: bool, lines: int, imports: array<int, array{groups: array<string, array>, skipped: array<string, string>}>}
	 * `accepted` est faux sur un exercice sans engagement ; `lines` compte les lignes lettrées
	 * des fichiers ; par import, `groups` porte les lignes prêtes pour prepareFromFec() de chaque groupe
	 * retenu, et `skipped` la raison de chaque groupe laissé (ABSENT, LETTERED).
	 */
	public static function getPlan(FinancialYear $eFinancialYear): array {

		$plan = [
			'accepted' => $eFinancialYear->isAccrualEnabled(),
			'lines' => 0,
			'imports' => [],
		];

		$cImport = Import::model()
			->select(['id', 'content', 'rules', 'openingAction'])
			->whereFinancialYear($eFinancialYear)
			->whereStatus(Import::DONE)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		// [id d'import => [ligne du fichier retenue par l'import, avec sa clé]]
		$linesByImport = [];
		$keysFec = [];

		foreach($cImport as $eImport) {

			$linesByImport[$eImport['id']] = self::readLines($eFinancialYear, $eImport);

			foreach($linesByImport[$eImport['id']] as $line) {
				$keysFec[$line['key']] = ($keysFec[$line['key']] ?? 0) + 1;
				if($line['lettering'] !== '') {
					$plan['lines']++;
				}
			}

		}

		if($plan['accepted'] === FALSE or $plan['lines'] === 0) {
			return $plan;
		}

		$cOperation = \journal\Operation::model()
			->select(['id', 'date', 'type', 'amount', 'document', 'description', 'accountLabel', 'lettering', 'import'])
			->whereFinancialYear($eFinancialYear)
			->or(
				fn() => $this->whereImport(NULL),
				fn() => $this->whereImport('IN', $cImport->getIds()),
			)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$operationsByKey = [];

		foreach($cOperation as $eOperation) {
			$key = self::getKey($eOperation['date'], $eOperation['type'], $eOperation['amount'], (string)$eOperation['document'], $eOperation['description'], $eOperation['accountLabel']);
			$operationsByKey[$key][] = $eOperation;
		}

		$positions = [];

		foreach($linesByImport as $importId => $lines) {

			$plan['imports'][$importId] = ['groups' => [], 'skipped' => []];

			foreach($lines as $line) {

				// Chaque occurrence d'une clé avance d'un rang, lettrée ou non, pour que l'appariement suive l'ordre du fichier
				$position = $positions[$line['key']] ?? 0;
				$positions[$line['key']] = $position + 1;

				if($line['lettering'] === '') {
					continue;
				}

				$group = $line['lettering'].'|'.$line['group'];

				if(isset($plan['imports'][$importId]['skipped'][$group])) {
					continue;
				}

				$operations = $operationsByKey[$line['key']] ?? [];

				if(count($operations) !== $keysFec[$line['key']]) {
					$plan['imports'][$importId]['skipped'][$group] = self::ABSENT;
					unset($plan['imports'][$importId]['groups'][$group]);
					continue;
				}

				$eOperation = $operations[$position];

				if($eOperation['lettering'] !== NULL) {
					$plan['imports'][$importId]['skipped'][$group] = self::LETTERED;
					unset($plan['imports'][$importId]['groups'][$group]);
					continue;
				}

				$plan['imports'][$importId]['groups'][$group][] = [
					'eOperation' => $eOperation,
					'lettering' => $line['lettering'],
					'letteredAt' => $line['letteredAt'],
					'group' => $line['group'],
				];

			}

		}

		return $plan;

	}

	/**
	 * Repose les lettres du plan, import par import dans l'ordre : prepareFromFec() lit les lettres déjà
	 * portées dans l'exercice, celles du fichier précédent comprises. Rend le nombre d'écritures lettrées
	 * et les lettres posées. L'appelant tient la transaction.
	 *
	 * @return array{operations: int, letterings: string[]}
	 */
	public static function restore(FinancialYear $eFinancialYear, array $plan): array {

		$restored = ['operations' => 0, 'letterings' => []];

		if($plan['accepted'] === FALSE) {
			return $restored;
		}

		foreach($plan['imports'] as $import) {

			if($import['groups'] === []) {
				continue;
			}

			$lines = array_merge(...array_values($import['groups']));

			\journal\LetteringLib::prepareFromFec($eFinancialYear, $lines);

			foreach($lines as $line) {

				// Ni build() ni formulaire : la lettre et sa date sont celles que prepareFromFec() a calculées, comme à l'import
				\journal\OperationLib::update($line['eOperation'], ['lettering', 'letteredAt']);

				$restored['operations']++;
				$restored['letterings'][$line['eOperation']['lettering']] = TRUE;

			}

		}

		$restored['letterings'] = array_keys($restored['letterings']);

		if($restored['letterings'] !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_OPERATION_LETTER_AUTO, ['letterings' => $restored['letterings']]);
		}

		return $restored;

	}

	/**
	 * Les lignes du fichier que l'import a écrites, dans l'ordre du fichier : treatImport() saute celles
	 * qui tombent hors de l'exercice, et les à-nouveaux quand l'utilisateur a choisi de les passer.
	 */
	private static function readLines(FinancialYear $eFinancialYear, Import $eImport): array {

		$contentLines = ImportLib::getContentLines($eImport['content']);
		$header = array_shift($contentLines);
		$delimiter = ImportLib::extractDelimiter($eImport['content']);
		$headerCols = explode($delimiter, $header);
		$headerModel = ImportLib::extractModel($headerCols);

		// Des règles gardées sans clé `tiers` existent (7 des 19 imports terminés de la dev, relevé le 14/12/2026) :
		// le compte est alors celui du fichier, le repli que treatImport() prend lui-même
		$tiers = $eImport['rules']['tiers'] ?? [];

		$lines = [];

		foreach($contentLines as $contentLine) {

			$cols = ImportLib::extractLineElements($delimiter, $contentLine, $headerCols, $headerModel);

			[
				$journalCode, , , $ecritureDate,
				$compteNum, , $compAuxNum, ,
				$pieceRef, , $ecritureLib,
				$debit, $credit,
				$ecritureLet, $dateLet,
			] = $cols;

			$date = \preaccounting\FecLib::toDate($ecritureDate);

			if(FinancialYearLib::isDateInFinancialYear($date, $eFinancialYear) === FALSE) {
				continue;
			}

			if($eImport['openingAction'] === Import::SKIP and ImportLib::isANouveau($cols, $eFinancialYear['startDate'])) {
				continue;
			}

			// Le montant et le sens comme treatImport() les écrit, d'un montant qu'extractLineElements() rend en chiffres à virgule décimale
			\Filter::normalize('float', $debit);
			\Filter::normalize('float', $credit);

			$amount = round((float)$debit - (float)$credit, 2);
			$accountLabel = ImportLib::getThirdPartyAccountNumber($tiers, (string)$compteNum, (string)$compAuxNum) ?? $compteNum;

			$lines[] = [
				'key' => self::getKey($date, $amount >= 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, abs($amount), (string)$pieceRef, (string)$ecritureLib, (string)$accountLabel),
				'lettering' => (string)$ecritureLet,
				'letteredAt' => ($dateLet === NULL or $dateLet === '') ? NULL : \preaccounting\FecLib::toDate($dateLet),
				'group' => $compteNum.'|'.$compAuxNum,
			];

		}

		return $lines;

	}

	private static function getKey(string $date, string $type, float $amount, string $document, string $description, string $accountLabel): string {
		return implode('|', [$date, $type, number_format($amount, 2, '.', ''), trim($document), trim($description), $accountLabel]);
	}

}
?>
