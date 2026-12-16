<?php
namespace bank;

/**
 * La lecture d'un relevé bancaire PDF, en tâche de fond (R-07) : la lecture de l'installation
 * (`ReaderLib::read()`) relève ce que le relevé imprime, sans rien calculer (R-08). Tout ce qui se calcule se
 * fait ici, en PHP et en centimes entiers : le contrôle des soldes et des totaux (R-10, R-11), la période (R-12), le
 * compte (R-14, R-15), la devise, puis les opérations des jours que n'a couverts aucun autre import du
 * compte (R-16, R-17).
 *
 * ⚠️ Un relevé porte le nom de la structure, son IBAN et les noms de ses tiers : rien de ce qui part à la
 * lecture ni de ce qui en revient ne passe dans une exception, celle d'une tâche de la file finissant dans
 * `dev\Error`.
 */
class StatementReadLib {

	const TREAT = 'bank.read';

	/** L'écart de date admis entre un mouvement d'un jour déjà couvert et son équivalent (R-16). */
	const EQUIVALENT_DAYS = 3;

	/**
	 * La durée laissée à la lecture d'un relevé de 30 pages au plus, sous les deux heures de
	 * `QueueLib::EXPIRE`.
	 */
	const DURATION = 30 * 60;

	/**
	 * Les refus d'avant R-06b que R-06c relit d'office, ceux d'un chiffre ou d'une date que l'OCR a mal lus, et
	 * ceux d'avant R-01b que R-01c relit pour donner au relevé de carte son motif propre.
	 */
	const REREAD_REFUSALS = [Import::NOT_STATEMENT, Import::BALANCE, Import::TOTALS, Import::PERIOD];

	/**
	 * Le consommateur de la file. `$read` remplace la lecture de l'installation dans les tests, avec la
	 * signature de `ReaderLib::read()`.
	 */
	public static function treatByTask(\queue\Task $eTask, ?\Closure $read = NULL): void {

		// La file tourne hors de toute page : l'import vit dans la base de la structure de la tâche, qu'il
		// faut connecter avant de le lire (CL-42). Une même passe du runner change de base à chaque structure.
		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$eImport = Import::model()
			->select(Import::getSelection())
			->whereId($eTask['element'])
			->get();

		// Un import supprimé pendant l'attente, seul ou avec son compte (CL-36), n'a plus rien à lire
		if($eImport->empty() or $eImport['status'] !== Import::PROCESSING) {
			return;
		}

		$deadline = \Clock::timestamp() + self::DURATION;

		$read ??= ReaderLib::read(...);

		// Une lecture qui lève à chaque essai laisserait l'import en cours pour toujours, la file ne
		// prévenant pas son consommateur : au dernier essai, il passe en lecture interrompue (CL-34), et
		// l'exception remonte quand même pour que la file compte l'échec et le signale.
		try {

			$pdf = ImportLib::getStatementContent($eImport) ?? throw new \Exception('Bank statement of import #'.$eImport['id'].' is missing from storage');

			[$reading, $source] = $read(ImportLib::getStatementText($eImport), $pdf, $eStructure, $deadline, self::getRefusal($eImport));

			self::write($eImport, $eStructure, $reading, source: $source);

		} catch(\queue\TaskPostponed $exception) {
			// Un report n'est pas un échec : la file ne compte pas l'essai
			throw $exception;
		} catch(\Throwable $exception) {

			if($eTask['tries'] + 1 >= \queue\QueueLib::TRIES) {
				self::fail($eImport, $eStructure);
			}

			throw $exception;

		}

	}

	/**
	 * Le motif de refus d'une lecture par le contrôle (`check()`), hors verrou, pour que la lecture choisisse
	 * entre ses lectures (R-06b) ; `write()` le refait sous verrou sur la lecture retenue. Le compte se lit au
	 * premier contrôle, une fois : un compte supprimé pendant la lecture ne refuse rien, et `write()` conclut
	 * sans rien écrire.
	 *
	 * @return \Closure(array): ?string
	 */
	private static function getRefusal(Import $eImport): \Closure {

		$eBankAccount = NULL;

		return function(array $reading) use($eImport, &$eBankAccount): ?string {

			$eBankAccount ??= BankAccount::model()
				->select(BankAccount::getSelection())
				->whereId($eImport['account'])
				->get();

			if($eBankAccount->empty()) {
				return NULL;
			}

			return self::check($reading, $eBankAccount)['refusal'];

		};

	}

	/**
	 * Le contrôle d'une lecture, sans rien écrire : le motif du refus et ses chiffres, ou les relevés
	 * contrôlés. Les montants sont rendus en centimes entiers, les dates en `Y-m-d`. Un refus de soldes ou
	 * de totaux porte la période du relevé fautif : la chronologie des imports le range là où il aurait
	 * comblé un trou (R2), sans que l'import couvre ces jours pour autant (R-26).
	 *
	 * @return array{refusal: ?string, details: array, statements: array}
	 */
	public static function check(array $reading, BankAccount $eBankAccount): array {

		$refuse = fn(string $refusal, array $details = []) => ['refusal' => $refusal, 'details' => $details, 'statements' => []];

		// R-01b : un relevé de compte qui détaille aussi les paiements par carte reste un relevé de compte (CL-110)
		if($reading['releve'] !== TRUE or $reading['releves'] === []) {
			return $refuse(($reading['carte'] === TRUE) ? Import::CARD_STATEMENT : Import::NOT_STATEMENT);
		}

		// CL-16 : seuls les relevés en euros s'importent, une devise non imprimée ne refuse rien
		if($reading['devise'] !== NULL and in_array(mb_strtoupper(trim($reading['devise'])), ['EUR', '€', 'EURO', 'EUROS'], TRUE) === FALSE) {
			return $refuse(Import::CURRENCY);
		}

		$reading = self::keepAccountStatements($reading, $eBankAccount);

		$accountsRead = array_unique(array_filter(array_map(self::normalizeAccount(...), array_merge(
			$reading['comptes'],
			array_column($reading['releves'], 'iban')
		))));

		$ibans = array_values(array_filter($accountsRead, self::isIban(...)));

		// Un IBAN dont la clé ne tombe pas juste a été mal lu : illisible, il ne désigne aucun compte (R-14).
		// À plus de deux caractères d'un IBAN valide du même relevé, il n'en est pas une lecture fautive mais
		// un autre compte (R-15) : refuser à tort ne coûte qu'un redépôt, accepter à tort mêlerait deux comptes.
		// Un numéro de compte que porte un IBAN lu est ce compte, imprimé sous sa forme courte : la plupart
		// des relevés impriment les deux.
		$accounts = array_values(array_filter($accountsRead, function(string $account) use($ibans) {

			if(self::isIbanShaped($account)) {

				if(self::isIban($account)) {
					return TRUE;
				}

				foreach($ibans as $iban) {
					if(levenshtein($iban, $account) <= 2) {
						return FALSE;
					}
				}

				return ($ibans !== []);

			}

			foreach($ibans as $iban) {
				if(str_contains($iban, $account)) {
					return FALSE;
				}
			}

			return TRUE;

		}));

		// R-15 : un PDF qui porte les mouvements de plusieurs comptes est refusé
		if(count($accounts) > 1) {
			return $refuse(Import::SEVERAL_ACCOUNTS);
		}

		// R-14 : l'IBAN lu se compare à celui du compte quand l'un et l'autre existent
		$ibanAccount = self::normalizeAccount($eBankAccount['iban'] ?? $eBankAccount['enableBankingIban']);
		$ibanRead = ($ibans === []) ? NULL : $ibans[0];

		if(
			$ibanAccount !== NULL and
			$ibanRead !== NULL and
			$ibanRead !== $ibanAccount
		) {
			// Seuls le pays, la clé et les quatre derniers caractères : de quoi reconnaître le compte sans garder son numéro (R-14)
			return $refuse(Import::ACCOUNT, ['ibanStart' => substr($ibanRead, 0, 4), 'ibanEnd' => substr($ibanRead, -4)]);
		}

		$statements = [];

		foreach($reading['releves'] as $position => $statement) {

			$from = self::parseDate($statement['debut']);
			$to = self::parseDate($statement['fin']);

			if($from === NULL or $to === NULL or $from > $to) {
				return $refuse(Import::PERIOD, ['statement' => $position + 1]);
			}

			// R-11 : sans ses deux soldes, un relevé ne se contrôle pas
			if($statement['solde_debut'] === NULL or $statement['solde_fin'] === NULL) {
				return $refuse(Import::BALANCE, ['statement' => $position + 1, 'from' => $from, 'to' => $to, 'opening' => self::getCents($statement['solde_debut']), 'closing' => self::getCents($statement['solde_fin'])]);
			}

			$movements = [];
			$debits = 0;
			$credits = 0;

			foreach($statement['mouvements'] as $movement) {

				$debit = self::getCents($movement['debit']);
				$credit = self::getCents($movement['credit']);

				// Un mouvement porte un montant dans une seule des deux colonnes
				if(($debit === NULL) === ($credit === NULL) or ($debit ?? $credit) < 0) {
					return $refuse(Import::UNREADABLE, ['statement' => $position + 1]);
				}

				$operation = self::parseMovementDate($movement['date_operation'], $from, $to);

				// R-12 : la date d'opération tombe dans la période, la date de valeur peut en sortir
				if($operation === NULL or $operation < $from or $operation > $to) {
					return $refuse(Import::PERIOD, ['statement' => $position + 1]);
				}

				$value = ($movement['date_valeur'] === NULL) ? NULL : self::parseValueDate($movement['date_valeur'], $operation);

				$debits += $debit ?? 0;
				$credits += $credit ?? 0;

				$movements[] = [
					'operation' => $operation,
					'value' => $value,
					'label' => $movement['libelle'],
					'amount' => ($credit !== NULL) ? $credit : -$debit,
				];

			}

			$opening = self::getCents($statement['solde_debut']);
			$closing = self::getCents($statement['solde_fin']);
			$totalDebits = self::getCents($statement['total_debits']);
			$totalCredits = self::getCents($statement['total_credits']);

			// R-10c : un seul mouvement lu dans la mauvaise colonne se remet dans la bonne, quand le solde et les deux totaux imprimés le désignent seul
			$flipped = self::getFlipped($movements, $debits, $credits, $opening, $closing, $totalDebits, $totalCredits);

			if($flipped !== NULL) {

				$amount = $movements[$flipped]['amount'];

				$movements[$flipped]['amount'] = -$amount;
				$debits += $amount;
				$credits -= $amount;

			}

			// R-10 : solde de début + crédits - débits = solde de fin, au centime
			if($opening + $credits - $debits !== $closing) {
				return $refuse(Import::BALANCE, [
					'statement' => $position + 1,
					'from' => $from,
					'to' => $to,
					'opening' => $opening,
					'closing' => $closing,
					'movements' => $credits - $debits,
					'gap' => $closing - ($opening + $credits - $debits),
				]);
			}

			// R-10, second contrôle : les totaux imprimés, quand ils le sont (CL-15)
			if(
				($totalDebits !== NULL and $totalDebits !== $debits) or
				($totalCredits !== NULL and $totalCredits !== $credits)
			) {
				return $refuse(Import::TOTALS, [
					'statement' => $position + 1,
					'from' => $from,
					'to' => $to,
					'debits' => $debits,
					'credits' => $credits,
					'totalDebits' => $totalDebits,
					'totalCredits' => $totalCredits,
				]);
			}

			$statements[] = [
				'from' => $from,
				'to' => $to,
				'movements' => $movements,
			];

		}

		return ['refusal' => NULL, 'details' => [], 'statements' => $statements];

	}

	/**
	 * Le rang du mouvement à changer de colonne (R-10c), ou NULL. La lecture d'un relevé range parfois un
	 * montant dans la colonne voisine, la mise en page du texte ne séparant pas toujours débits et crédits.
	 * Les totaux imprimés doivent s'accorder aux deux soldes, et le mouvement changé de colonne rendre justes,
	 * au centime, les deux totaux : un autre défaut de lecture ne remplit pas ces égalités par hasard. Sans totaux imprimés, le solde seul ne
	 * désigne pas le mouvement, et rien ne change. Deux mouvements qui conviennent, de même montant dans la
	 * même colonne, ne disent pas lequel a été mal lu : rien ne change non plus.
	 */
	private static function getFlipped(array $movements, int $debits, int $credits, int $opening, int $closing, ?int $totalDebits, ?int $totalCredits): ?int {

		if(
			$totalDebits === NULL or
			$totalCredits === NULL or
			$opening + $totalCredits - $totalDebits !== $closing or
			($totalDebits === $debits and $totalCredits === $credits)
		) {
			return NULL;
		}

		$found = [];

		foreach($movements as $position => $movement) {

			$amount = $movement['amount'];

			if(
				$debits + $amount === $totalDebits and
				$credits - $amount === $totalCredits
			) {
				$found[] = $position;
			}

		}

		return (count($found) === 1) ? $found[0] : NULL;

	}

	/**
	 * Les opérations bancaires d'un relevé contrôlé, lues sur la date d'opération comme l'OFX et la
	 * synchronisation lisent la couverture d'un relevé (R-16c). L'identifiant porte l'import, puis la date
	 * d'opération et le rang du mouvement dans sa journée, compté sur le fichier entier, deux relevés d'un même
	 * PDF pouvant partager leur jour de bascule. Deux relevés qui se recoupent n'ont pas forcément le même rang pour le
	 * même mouvement : sans l'import, un mouvement sans équivalent hériterait de l'identifiant d'une opération
	 * de l'autre relevé et ne pourrait plus être importé (R-16b, CL-92).
	 *
	 * Un mouvement d'un jour qu'un autre import du compte couvre déjà n'est pas importé (R-16, R-17) : il
	 * cherche son équivalent parmi les opérations du compte et les mouvements en attente des autres relevés
	 * (R-16e). Apparié, il est écarté et compté avec l'import qui couvre son jour (R-23) ; sans équivalent,
	 * il attend que l'utilisateur l'importe ou l'ignore (R-16d), et n'est pas une opération tant qu'il attend.
	 *
	 * Un mouvement importé dont le jour borde un import qui couvre (la veille de son début, le lendemain de sa
	 * fin) est relevé à part quand une opération du compte pourrait être la même (R-16e) : le jour frontière
	 * est celui où deux sources découpent différemment la même journée, et le mouvement peut y être importé
	 * deux fois (CL-25). Sans opération équivalente, rien ne le distingue d'un mouvement ordinaire, et deux
	 * relevés mensuels qui se suivent ne portent aucun avertissement.
	 *
	 * Le jour de bord de deux relevés PDF dont les soldes s'enchaînent n'est couvert par aucun des deux
	 * (R-16g) : un mouvement de ce jour ne cherche pas son équivalent chez le voisin, et un jour voisin n'est
	 * pas relevé comme frontière contre lui (CL-115). Un OFX ou une synchronisation le couvre toujours (CL-114).
	 *
	 * @param array<string, int[]> $chained par jour de bord, les relevés enchaînés (getChained())
	 * @return array{\Collection, list<array>, list<array>, array<string, array>} les opérations ; par import qui couvre, les mouvements écartés et leurs jours ; les jours frontières ; les mouvements en attente, par identifiant
	 */
	public static function getCashflows(array $statements, Import $eImport, BankAccount $eBankAccount, array $periodsCovered, array $chained): array {

		$cCashflow = new \Collection();
		$covered = [];
		$bordering = [];

		$cThirdParty = \thirdParty\ThirdPartyLib::getAll(new \Search());

		foreach(self::getEntries($statements, $eImport) as $fitid => $entry) {

			$day = $entry['bookingDate'];

			$importCovering = ImportLib::getCovering($day, $periodsCovered, $chained[$day] ?? []);

			if($importCovering !== NULL) {
				$covered[$fitid] = $entry + ['import' => $importCovering];
				continue;
			}

			$dayNext = date('Y-m-d', strtotime($day.' + 1 day'));
			$dayPrevious = date('Y-m-d', strtotime($day.' - 1 day'));

			$importNext = ImportLib::getCovering($dayNext, $periodsCovered, $chained[$dayNext] ?? []);
			$importPrevious = ImportLib::getCovering($dayPrevious, $periodsCovered, $chained[$dayPrevious] ?? []);

			if($importNext !== NULL or $importPrevious !== NULL) {
				$bordering[$fitid] = $entry + ['import' => $importNext ?? $importPrevious, 'side' => ($importNext !== NULL) ? 'before' : 'after'];
			}

			$cCashflow->append(self::getCashflow($entry, $eImport, $eBankAccount, $cThirdParty));

		}

		$equivalents = self::getEquivalents($covered, self::getCandidates($eBankAccount, $covered, $eImport), $chained);

		$coveredBy = [];
		$pending = [];

		foreach($covered as $fitid => $entry) {

			if($equivalents[$fitid] === NULL) {
				$pending[$fitid] = $entry;
			} else {
				$coveredBy = self::addCovered($coveredBy, $entry);
			}

		}

		return [$cCashflow, self::sortCovered($coveredBy), self::getFrontier($eBankAccount, $bordering), $pending];

	}

	/**
	 * Les mouvements d'un relevé contrôlé, par identifiant, que la lecture importe ou met en attente et que la
	 * reprise de R-16h relit dans `raw` : l'identifiant ne se calcule qu'ici, pour que les deux le retrouvent.
	 *
	 * @return array<string, array>
	 */
	private static function getEntries(array $statements, Import $eImport): array {

		$entries = [];
		$ranks = [];
		$position = 0;

		foreach($statements as $statement) {

			foreach($statement['movements'] as $movement) {

				$day = $movement['operation'];

				$ranks[$day] = ($ranks[$day] ?? 0) + 1;
				$fitid = 'PDF-'.$eImport['id'].'-'.str_replace('-', '', $day).'-'.$ranks[$day];

				$lines = preg_split('/\R/u', trim($movement['label']));
				$name = trim($lines[0]);
				$memo = mb_substr(trim(preg_replace('/\s*\R\s*/u', ' ', trim($movement['label']))), 0, 255);

				$entries[$fitid] = [
					'fitid' => $fitid,
					'date' => $movement['value'] ?? $day,
					'bookingDate' => $day,
					'type' => ($movement['amount'] >= 0) ? Cashflow::CREDIT : Cashflow::DEBIT,
					'amount' => $movement['amount'],
					'name' => ($name === '') ? $memo : $name,
					'memo' => $memo,
					'apiOrder' => $position,
				];

				$position++;

			}

		}

		return $entries;

	}

	/**
	 * Les relevés PDF du compte dont les soldes s'enchaînent à ceux d'une lecture, par jour de bord (R-16g) :
	 * l'un finit le jour où l'autre commence, et le solde de fin du premier vaut au centime le solde de début
	 * du second. Ce jour-là, chacun porte sa part de la journée, et aucun ne double l'autre. Seuls les imports
	 * dont la période touche un bord de la lecture sont relus.
	 *
	 * @param array $periods les périodes qui couvrent, de ImportLib::getCovered()
	 * @return array<string, int[]> par jour de bord, les imports enchaînés
	 */
	private static function getChained(array $periods, array $reading): array {

		$boundaries = self::getBoundaries($reading);
		$imports = [];

		foreach($periods as $period) {

			foreach($boundaries as $boundary) {

				if(
					$period['source'] === Import::PDF and
					($period['to'] === $boundary['from'] or $period['from'] === $boundary['to'])
				) {
					$imports[] = $period['import'];
					break;
				}

			}

		}

		if($imports === []) {
			return [];
		}

		$cImport = Import::model()
			->select(['id', 'raw'])
			->whereId('IN', $imports)
			->getCollection();

		$readingsNeighbor = [];

		foreach($cImport as $eImport) {
			$readingsNeighbor[$eImport['id']] = json_decode($eImport['raw'], TRUE);
		}

		return self::getChainedFrom($boundaries, $readingsNeighbor);

	}

	/**
	 * Les jours de bord enchaînés d'après les lectures déjà décodées, que le contrôle de la reprise lit lui-même
	 * sans connecter aucune base (getChainedPending()).
	 *
	 * @param array<int, array> $readingsNeighbor par import, la lecture gardée dans `raw`
	 * @return array<string, int[]>
	 */
	private static function getChainedFrom(array $boundaries, array $readingsNeighbor): array {

		$chained = [];

		foreach($readingsNeighbor as $import => $readingNeighbor) {

			foreach(self::getBoundaries($readingNeighbor) as $boundaryNeighbor) {

				foreach($boundaries as $boundary) {

					if($boundaryNeighbor['to'] === $boundary['from'] and $boundaryNeighbor['closing'] === $boundary['opening']) {
						$chained[$boundary['from']][] = $import;
					} else if($boundaryNeighbor['from'] === $boundary['to'] and $boundaryNeighbor['opening'] === $boundary['closing']) {
						$chained[$boundary['to']][] = $import;
					}

				}

			}

		}

		return array_map(fn(array $imports) => array_values(array_unique($imports)), $chained);

	}

	/**
	 * Les bornes de chaque relevé d'une lecture, soldes en centimes, lues comme check() les lit : les soldes d'un
	 * relevé importé ne sont gardés que dans sa lecture.
	 *
	 * @return list<array{from: ?string, to: ?string, opening: ?int, closing: ?int}>
	 */
	private static function getBoundaries(array $reading): array {

		return array_map(fn(array $statement) => [
			'from' => self::parseDate($statement['debut']),
			'to' => self::parseDate($statement['fin']),
			'opening' => self::getCents($statement['solde_debut']),
			'closing' => self::getCents($statement['solde_fin']),
		], $reading['releves']);

	}

	/**
	 * L'opération d'un mouvement du relevé, importé à la lecture ou plus tard depuis l'attente. Le tiers
	 * suggéré se calcule au moment d'importer : celui du mouvement en attente aurait vieilli.
	 */
	private static function getCashflow(array $entry, Import $eImport, BankAccount $eBankAccount, \Collection $cThirdParty): Cashflow {

		return new Cashflow([
			'date' => $entry['date'],
			'bookingDate' => $entry['bookingDate'],
			'type' => $entry['type'],
			'amount' => $entry['amount'] / 100,
			'name' => $entry['name'],
			'memo' => $entry['memo'],
			'fitid' => $entry['fitid'],
			'account' => $eBankAccount,
			'import' => $eImport,
			'apiOrder' => $entry['apiOrder'],
			'suggestedThirdParty' => \thirdParty\ThirdPartyLib::getByCashflow($cThirdParty, new Cashflow(['name' => $entry['name'], 'memo' => $entry['memo'], 'type' => $entry['type']])),
		]);

	}

	/**
	 * Les équivalents possibles des mouvements d'un relevé sur des jours déjà couverts, sous la forme des
	 * mouvements (date, sens, montant en centimes) : les opérations du compte, quels que soient leur import
	 * et leur source (R-16), puis les mouvements en attente des autres relevés du compte (R-16e), sur la
	 * période des mouvements élargie de l'écart admis. Les opérations viennent d'abord, par identifiant
	 * croissant : c'est l'ordre qui départage deux équivalents à la même distance. Chacun porte l'import qui
	 * le contient, que l'appariement écarte au jour de bord d'un relevé enchaîné (R-16g).
	 *
	 * @return array<int|string, array> par identifiant de l'opération, ou par « <import>-<fitid> » pour un mouvement en attente
	 */
	private static function getCandidates(BankAccount $eBankAccount, array $movements, Import $eImportExcluded): array {

		if($movements === []) {
			return [];
		}

		[$from, $to] = self::getWindow($movements);

		$candidates = self::getCashflowCandidates($eBankAccount, $from, $to);

		foreach(ImportLib::getPendingAround($eBankAccount, $from, $to, $eImportExcluded) as $eImport) {

			foreach($eImport->getPending() as $fitid => $entry) {

				if(max(self::getDates($entry)) < $from or min(self::getDates($entry)) > $to) {
					continue;
				}

				// L'import d'un mouvement en attente est celui qui couvre son jour, le candidat est rattaché au relevé qui l'attend
				$candidates[$eImport['id'].'-'.$fitid] = ['import' => $eImport['id']] + $entry;

			}

		}

		return $candidates;

	}

	/**
	 * La période des mouvements, date d'opération et date de valeur comprises, élargie de l'écart de date admis
	 * entre deux équivalents.
	 *
	 * @return array{string, string}
	 */
	public static function getWindow(array $movements): array {

		$dates = array_merge(...array_map(self::getDates(...), array_values($movements)));

		return [
			date('Y-m-d', strtotime(min($dates).' - '.self::EQUIVALENT_DAYS.' days')),
			date('Y-m-d', strtotime(max($dates).' + '.self::EQUIVALENT_DAYS.' days'))
		];

	}

	/**
	 * Les jours frontières (CL-25), avec les seuls mouvements qu'une opération du compte pourrait doubler. Les
	 * mouvements en attente des autres relevés n'y comptent pas : n'étant pas des opérations, ils ne peuvent
	 * pas avoir été importés.
	 *
	 * @param array<string, array> $bordering par identifiant, les mouvements importés d'un jour qui borde un import qui couvre
	 */
	private static function getFrontier(BankAccount $eBankAccount, array $bordering): array {

		if($bordering === []) {
			return [];
		}

		[$from, $to] = self::getWindow($bordering);

		return self::getFrontierFrom($bordering, self::getCashflowCandidates($eBankAccount, $from, $to));

	}

	/**
	 * Les jours frontières d'après des candidats déjà lus, que la reprise des relevés lus avant CL-25 lit
	 * elle-même dans la base qu'elle migre (`MigrateLib`).
	 *
	 * @param array<string, array> $bordering par identifiant, avec `bookingDate`, `import` et `side` en plus de la forme de getEquivalents()
	 */
	public static function getFrontierFrom(array $bordering, array $candidates): array {

		$frontier = [];

		foreach(self::getEquivalents($bordering, $candidates) as $fitid => $equivalent) {

			if($equivalent === NULL) {
				continue;
			}

			$entry = $bordering[$fitid];
			$day = $entry['bookingDate'];
			$date = $entry['date'];

			// La liste des opérations filtre sur la date de valeur : le lien « le voir » prend celles des mouvements
			$frontier[$day] ??= ['day' => $day, 'import' => $entry['import'], 'side' => $entry['side'], 'count' => 0, 'from' => $date, 'to' => $date];
			$frontier[$day]['count']++;
			$frontier[$day]['from'] = min($frontier[$day]['from'], $date);
			$frontier[$day]['to'] = max($frontier[$day]['to'], $date);

		}

		ksort($frontier);

		return array_values($frontier);

	}

	private static function getCashflowCandidates(BankAccount $eBankAccount, string $from, string $to): array {

		$candidates = [];

		foreach(CashflowLib::getEquivalentCandidates($eBankAccount, $from, $to) as $eCashflow) {
			$candidates[$eCashflow['id']] = [
				'date' => $eCashflow['date'],
				'bookingDate' => $eCashflow['bookingDate'],
				'type' => $eCashflow['type'],
				'amount' => (int)round($eCashflow['amount'] * 100),
				'import' => $eCashflow['import']['id'],
			];
		}

		return $candidates;

	}

	/**
	 * Apparie un pour un chaque mouvement à un équivalent : même sens, même montant au centime, une date à
	 * EQUIVALENT_DAYS jours au plus. L'écart est le plus petit entre les dates d'opération et de valeur des deux
	 * côtés : un relevé PDF peut dater la valeur d'un prélèvement mensuel du 1er quand il l'inscrit le 10, et
	 * l'OFX ou la synchronisation de la même banque ne gardent pas forcément la même date que lui.
	 * L'appariement se fait par passes d'écart de date croissant, chacune sur tous les mouvements encore libres :
	 * au plus proche dans l'ordre du relevé, un mouvement du 1er prendrait l'opération du 2 que seul celui du 4
	 * pouvait apparier, et laisserait ce dernier en attente à tort. À écart égal, l'ordre du relevé puis l'ordre
	 * des candidats départagent.
	 *
	 * Un mouvement du jour de bord de deux relevés enchaînés ne s'apparie à rien du voisin (R-16g), quel que
	 * soit l'écart : les deux portent chacun leur part de la journée. Un seul jeu de candidats sert à tous les
	 * mouvements, pour qu'un candidat ne serve qu'une fois.
	 *
	 * @param array<string, array> $movements par identifiant, avec `date`, `type` et `amount` en centimes, et `bookingDate` dès qu'un jour est enchaîné
	 * @param array<int|string, array> $candidates de la même forme, avec `import` dès qu'un jour est enchaîné
	 * @param array<string, int[]> $chained par jour de bord, les relevés enchaînés (getChained())
	 * @return array<string, int|string|null> pour chaque mouvement, la clé de son équivalent ou NULL
	 */
	public static function getEquivalents(array $movements, array $candidates, array $chained = []): array {

		$equivalents = array_fill_keys(array_keys($movements), NULL);
		$taken = [];

		for($gap = 0; $gap <= self::EQUIVALENT_DAYS; $gap++) {

			foreach($movements as $key => $movement) {

				if($equivalents[$key] !== NULL) {
					continue;
				}

				$importsExcluded = ($chained === []) ? [] : ($chained[$movement['bookingDate']] ?? []);

				foreach($candidates as $candidateKey => $candidate) {

					if(
						isset($taken[$candidateKey]) === FALSE and
						($importsExcluded === [] or in_array($candidate['import'], $importsExcluded, TRUE) === FALSE) and
						$candidate['type'] === $movement['type'] and
						$candidate['amount'] === $movement['amount'] and
						self::getGap($candidate, $movement) === $gap
					) {
						$equivalents[$key] = $candidateKey;
						$taken[$candidateKey] = TRUE;
						break;
					}

				}

			}

		}

		return $equivalents;

	}

	/** Le plus petit écart, en jours, entre une date de l'un et une date de l'autre. */
	private static function getGap(array $candidate, array $movement): int {

		$gaps = [];

		foreach(self::getDates($candidate) as $dateCandidate) {
			foreach(self::getDates($movement) as $dateMovement) {
				$gaps[] = self::getDaysBetween($dateCandidate, $dateMovement);
			}
		}

		return min($gaps);

	}

	/**
	 * La date de valeur et la date d'opération d'un mouvement ou d'une opération, la seconde étant facultative.
	 *
	 * @return list<string>
	 */
	private static function getDates(array $movement): array {
		return array_values(array_unique(array_filter([$movement['date'], $movement['bookingDate'] ?? NULL])));
	}

	/** Arrondi : un jour de changement d'heure compte 23 ou 25 heures. */
	private static function getDaysBetween(string $date1, string $date2): int {
		return (int)round(abs(strtotime($date1) - strtotime($date2)) / 86400);
	}

	/**
	 * Compte un mouvement écarté avec l'import qui couvre son jour, qu'il le soit à la lecture, à la main
	 * (R-16d) ou au geste parce que son équivalent est apparu entre-temps (CL-89) : la ligne des ignorés
	 * porte sur les jours, et non sur les mouvements de l'import qui couvre.
	 */
	private static function addCovered(array $coveredBy, array $entry): array {

		$import = $entry['import'];
		$day = $entry['bookingDate'];

		foreach($coveredBy as $position => $covered) {

			if($covered['import'] === $import) {

				$coveredBy[$position]['count']++;
				$coveredBy[$position]['from'] = min($covered['from'], $day);
				$coveredBy[$position]['to'] = max($covered['to'], $day);

				return $coveredBy;

			}

		}

		$coveredBy[] = ['import' => $import, 'count' => 1, 'from' => $day, 'to' => $day];

		return $coveredBy;

	}

	/**
	 * L'inverse d'addCovered() : retire un mouvement du compte du premier des imports donnés, dans leur ordre,
	 * qui en compte encore un sur son jour, et l'entrée avec son dernier mouvement. Ses bornes restent, le compte
	 * ne disant pas quels jours portaient les autres. Le compte reste tel quel si aucun n'en porte : un
	 * mouvement absent des opérations peut l'être aussi parce que son opération a été supprimée depuis.
	 *
	 * @param int[] $imports
	 */
	private static function removeCovered(array $coveredBy, string $day, array $imports): array {

		foreach($imports as $import) {

			foreach($coveredBy as $position => $covered) {

				if(
					$covered['import'] === $import and
					$covered['from'] <= $day and $day <= $covered['to']
				) {

					if($covered['count'] === 1) {
						unset($coveredBy[$position]);
					} else {
						$coveredBy[$position]['count']--;
					}

					return array_values($coveredBy);

				}

			}

		}

		return $coveredBy;

	}

	private static function sortCovered(array $coveredBy): array {

		usort($coveredBy, fn(array $covered1, array $covered2) => strcmp($covered1['from'], $covered2['from']));

		return $coveredBy;

	}

	/**
	 * Écrit ce que la lecture a rendu : le refus et ses chiffres, ou les opérations. La transaction s'ouvre
	 * après la lecture, qui dure des minutes. Le compte se verrouille d'abord, l'import ensuite, dans
	 * l'ordre de `BankAccountLib::delete()` : deux relevés du même compte, ou un relevé et une
	 * synchronisation, s'écrivent l'un après l'autre et le second voit la couverture du premier (CL-29,
	 * CL-30). L'import relu sous verrou n'est écrit que s'il est encore en cours : supprimé pendant la
	 * lecture, seul ou avec son compte (CL-36), il n'a plus rien à recevoir.
	 */
	private static function write(Import $eImport, \structure\Structure $eStructure, ?array $reading, ?string $refusal = NULL, ?string $source = NULL): void {

		Import::model()->beginTransaction();

		try {

			$eBankAccount = BankAccount::model()
				->select(BankAccount::getSelection())
				->whereId($eImport['account'])
				->getForUpdate();

			$eImportLocked = Import::model()
				->select(['id', 'status'])
				->whereId($eImport['id'])
				->getForUpdate();

			if(
				$eBankAccount->empty() or
				$eImportLocked->empty() or
				$eImportLocked['status'] !== Import::PROCESSING
			) {
				Import::model()->commit();
				return;
			}

			// Contrôlé sous verrou : l'IBAN du compte a pu changer pendant la lecture, et le compte être désactivé (R-43)
			if($eBankAccount->acceptImport() === FALSE) {
				$check = ['refusal' => Import::INACTIVE_ACCOUNT, 'details' => [], 'statements' => []];
			} else if($reading === NULL) {
				$check = ['refusal' => $refusal, 'details' => [], 'statements' => []];
			} else {
				$check = self::check($reading, $eBankAccount);
			}

			$eImport['raw'] = ($reading === NULL) ? NULL : json_encode($reading, JSON_UNESCAPED_UNICODE);
			$eImport['processedAt'] = new \Sql('NOW()');

			// Un refus ne pose jamais la période : un import sans période ne couvre aucun jour
			if($check['refusal'] !== NULL) {

				$eImport['status'] = Import::REFUSED;
				$eImport['refusal'] = $check['refusal'];
				$eImport['result'] = $check['details'] + self::getReadingSource($source);

				Import::model()->update($eImport, $eImport->extracts(['status', 'refusal', 'result', 'raw', 'processedAt']));

				Import::model()->commit();
				return;

			}

			$statements = $check['statements'];

			$eImport['startDate'] = min(array_column($statements, 'from')).' 00:00:00';
			$eImport['endDate'] = max(array_column($statements, 'to')).' 23:59:59';

			$periodsCovered = ImportLib::getCovered($eBankAccount, $eImport);
			$chained = self::getChained($periodsCovered, $reading);

			[$cCashflow, $coveredBy, $frontier, $pending] = self::getCashflows($statements, $eImport, $eBankAccount, $periodsCovered, $chained);

			$eImport['result'] = CashflowLib::insertMultiple($cCashflow) + [
				'covered' => array_sum(array_column($coveredBy, 'count')),
				'coveredBy' => $coveredBy,
				'frontier' => $frontier,
				'pending' => $pending,
				'ignored' => [],
				'chained' => array_keys($chained),
			] + self::getReadingSource($source);

			$eImport['status'] = self::getStatus($eImport['result']);
			// Un relevé relu après un refus ne garde pas le motif de sa lecture précédente
			$eImport['refusal'] = NULL;

			Import::model()->update($eImport, $eImport->extracts(['status', 'refusal', 'result', 'startDate', 'endDate', 'raw', 'processedAt']));

		} catch(\Throwable $exception) {
			Import::model()->rollBack();
			throw $exception;
		}

		Import::model()->commit();

		ImportLib::afterImport($eStructure, $eImport['account'], $cCashflow, $eImport['result']['imported']);

		\preaccounting\SuggestionLib::calculateSuggestionsByStructure($eStructure, $eImport['id']);

	}

	/**
	 * La source de la lecture écrite (R-06b, R-06d), une valeur que choisit la lecture et que le résultat garde pour dire
	 * d'où vient un refus ou un import. Un refus qui ne la porte pas a été lu avant R-06b : c'est ce qui le désigne à la
	 * relecture d'office (R-06c).
	 */
	private static function getReadingSource(?string $source): array {
		return ($source === NULL) ? [] : ['reading' => $source];
	}

	/**
	 * Les relevés refusés avant R-06b et R-01b que R-06c et R-01c relisent, sans connecter aucune base : refusés
	 * pour l'un des motifs de `REREAD_REFUSALS`, sans source de lecture, et dont le fichier est encore au stockage. Le contrôle des
	 * deux fiches de migration lit cette liste, vide une fois la relecture jouée.
	 * Un compte désactivé n'en a aucun : il ne reçoit pas de dépôt (R-42), et la relecture ne ferait que
	 * remplacer le motif d'origine par le sien, sans rien importer.
	 *
	 * @return array<int, int[]> les imports, par structure
	 */
	public static function getRefusedToReread(?int $structureId = NULL): array {

		$database = \structure\Structure::model()->pdo();

		$refusals = implode(', ', array_map(fn(string $refusal) => $database->api->quote($refusal), self::REREAD_REFUSALS));

		$refused = [];

		foreach(\structure\StructureLib::getDatabasesWithTable(Import::model()->getTable()) as $id => $base) {

			if($structureId !== NULL and $id !== $structureId) {
				continue;
			}

			$imports = $database->select('
				SELECT id, hash FROM '.$database->api->field($base).'.'.$database->api->field(Import::model()->getTable()).'
				WHERE source = '.$database->api->quote(Import::PDF).' AND status = '.$database->api->quote(Import::REFUSED).'
				AND refusal IN ('.$refusals.') AND JSON_EXTRACT(result, \'$.reading\') IS NULL
				AND account NOT IN (
					SELECT id FROM '.$database->api->field($base).'.'.$database->api->field(BankAccount::model()->getTable()).'
					WHERE status = '.$database->api->quote(BankAccount::INACTIVE).'
				)
			')->fetchAll(\PDO::FETCH_ASSOC);

			foreach($imports as $import) {

				if(ImportLib::getStatementPath(new Import(['hash' => $import['hash']])) !== NULL) {
					$refused[$id][] = (int)$import['id'];
				}

			}

		}

		return $refused;

	}

	/**
	 * Les relevés lus avant R-16g que R-16h reprend, sans connecter aucune base : un relevé PDF partiel ou sans
	 * opération, dont un mouvement en attente ou écarté tombe sur un jour de bord enchaîné à un autre relevé
	 * du compte. Un relevé lu depuis R-16g, ou repris, porte ses jours de bord dans `result.chained` et n'y
	 * figure plus : c'est ce qui fait basculer le contrôle de la fiche de migration.
	 *
	 * @return array<int, int[]> les imports, par structure
	 */
	public static function getChainedPending(?int $structureId = NULL): array {

		$chainedPending = [];

		foreach(self::getChainedByStructure($structureId) as $id => $imports) {

			foreach($imports as $import => ['status' => $status, 'result' => $result, 'chained' => $chained]) {

				if(
					in_array($status, [Import::PARTIAL, Import::NONE], TRUE) and
					array_key_exists('chained', $result) === FALSE and
					self::hasChainedMovements(new Import(['result' => $result]), $chained)
				) {
					$chainedPending[$id][] = $import;
				}

			}

		}

		return $chainedPending;

	}

	/**
	 * Les relevés dont un mouvement à trancher nomme encore le relevé enchaîné à son jour de bord, comme la
	 * reprise de `migration/2026-10-29-releves-jour-de-bord.md` l'a écrit avant R-16i, sans connecter aucune base.
	 * Seul un relevé repris porte `result.chained` : celui qui attend encore cette reprise en importe les
	 * mouvements, il ne les détache pas. Un relevé repris par detachChained() n'y figure plus : c'est ce qui fait basculer le contrôle de la
	 * fiche de migration.
	 *
	 * @return array<int, int[]> les imports, par structure
	 */
	public static function getPendingOnNeighbor(?int $structureId = NULL): array {

		$pendingOnNeighbor = [];

		foreach(self::getChainedByStructure($structureId) as $id => $imports) {

			foreach($imports as $import => ['result' => $result, 'chained' => $chained]) {

				if(
					array_key_exists('chained', $result) and
					self::hasPendingOnNeighbor(new Import(['result' => $result]), $chained)
				) {
					$pendingOnNeighbor[$id][] = $import;
				}

			}

		}

		return $pendingOnNeighbor;

	}

	/**
	 * Les relevés PDF qui couvrent leur période, avec leurs jours de bord enchaînés à un autre relevé du compte,
	 * lus en SQL brut sur chaque base : `connectDatabase()` migre la base qu'il ouvre.
	 *
	 * @return array<int, array<int, array{status: string, result: array, chained: array}>> par structure et par import
	 */
	private static function getChainedByStructure(?int $structureId): array {

		$database = \structure\Structure::model()->pdo();

		$statuses = implode(', ', array_map(fn(string $status) => $database->api->quote($status), [Import::FULL, Import::PARTIAL, Import::NONE]));

		$chainedByStructure = [];

		foreach(\structure\StructureLib::getDatabasesWithTable(Import::model()->getTable()) as $id => $base) {

			if($structureId !== NULL and $id !== $structureId) {
				continue;
			}

			$imports = $database->select('
				SELECT id, account, status, result, raw FROM '.$database->api->field($base).'.'.$database->api->field(Import::model()->getTable()).'
				WHERE source = '.$database->api->quote(Import::PDF).' AND status IN ('.$statuses.') AND startDate IS NOT NULL
				ORDER BY id
			')->fetchAll(\PDO::FETCH_ASSOC);

			$readings = [];

			foreach($imports as $import) {
				$readings[(int)$import['id']] = json_decode($import['raw'], TRUE);
			}

			foreach($imports as $import) {

				$readingsNeighbor = [];

				foreach($imports as $importNeighbor) {

					if($importNeighbor['id'] !== $import['id'] and $importNeighbor['account'] === $import['account']) {
						$readingsNeighbor[(int)$importNeighbor['id']] = $readings[(int)$importNeighbor['id']];
					}

				}

				$chainedByStructure[$id][(int)$import['id']] = [
					'status' => $import['status'],
					'result' => json_decode($import['result'], TRUE),
					'chained' => self::getChainedFrom(self::getBoundaries($readings[(int)$import['id']]), $readingsNeighbor),
				];

			}

		}

		return $chainedByStructure;

	}

	/** Un mouvement à trancher d'un jour de bord qui nomme le relevé enchaîné à ce jour. */
	private static function hasPendingOnNeighbor(Import $eImport, array $chained): bool {

		foreach($eImport->getPending() as $entry) {

			if(in_array($entry['import'], $chained[$entry['bookingDate']] ?? [], TRUE)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/** Un mouvement en attente d'un jour de bord, ou écarté ce jour-là, contre le relevé enchaîné ou un autre import. */
	private static function hasChainedMovements(Import $eImport, array $chained): bool {

		foreach($eImport->getPending() as $entry) {

			if(isset($chained[$entry['bookingDate']])) {
				return TRUE;
			}

		}

		foreach($eImport['result']['coveredBy'] as $covered) {

			foreach(array_keys($chained) as $day) {

				if($covered['from'] <= $day and $day <= $covered['to']) {
					return TRUE;
				}

			}

		}

		return FALSE;

	}

	/**
	 * R-16i : reprend un relevé dont la reprise de `migration/2026-10-29-releves-jour-de-bord.md` a remis des
	 * mouvements à trancher sous le relevé enchaîné à leur jour de bord. Chacun prend l'import qui couvre son jour
	 * hors du relevé enchaîné, et aucun le plus souvent : il ne retient plus le voisin (R-22), et sa ligne ne nomme
	 * plus d'import.
	 *
	 * @return int les mouvements détachés
	 */
	public static function detachChained(Import $eImport): int {

		// La reprise ne connaît que l'identifiant du relevé, et le verrou se prend sur son compte
		$eImport = Import::model()
			->select(['id', 'account'])
			->whereId($eImport['id'])
			->get();

		if($eImport->empty()) {
			return 0;
		}

		Import::model()->beginTransaction();

		try {

			[$eBankAccount, $eImportLocked] = self::lockPending($eImport);

			if($eImportLocked->empty()) {
				Import::model()->commit();
				return 0;
			}

			$result = $eImportLocked['result'];

			// Un relevé que la reprise de jour de bord n'a pas encore repris en importera ces mouvements, il ne les détache pas
			if(array_key_exists('chained', $result) === FALSE) {
				Import::model()->commit();
				return 0;
			}

			$periodsCovered = ImportLib::getCovered($eBankAccount, $eImportLocked);
			$chained = self::getChained($periodsCovered, json_decode($eImportLocked['raw'], TRUE));

			$detached = 0;

			foreach($eImportLocked->getPending() as $fitid => $entry) {

				$day = $entry['bookingDate'];

				if(in_array($entry['import'], $chained[$day] ?? [], TRUE)) {
					$result['pending'][$fitid]['import'] = ImportLib::getCovering($day, $periodsCovered, $chained[$day]);
					$detached++;
				}

			}

			if($detached > 0) {
				self::updatePending($eImportLocked, $result);
			}

		} catch(\Throwable $exception) {
			Import::model()->rollBack();
			throw $exception;
		}

		Import::model()->commit();

		return $detached;

	}

	/**
	 * R-16h : reprend un relevé lu avant R-16g. Ses mouvements en attente d'un jour de bord qu'aucun autre import
	 * ne couvre s'importent, compte désactivé compris, par le geste « Importer ». Puis ceux du même jour que la
	 * lecture a écartés se rangent de nouveau (remitChained()). L'attente se vide d'abord, pour qu'un mouvement
	 * remis à trancher ne s'importe pas dans la même passe.
	 *
	 * @return array{imported: int, pending: int} les mouvements importés, et ceux remis à trancher
	 */
	public static function importChained(Import $eImport, \structure\Structure $eStructure): array {

		$eImport = Import::model()
			->select(['id', 'account', 'result', 'raw'])
			->whereId($eImport['id'])
			->whereSource(Import::PDF)
			->get();

		if($eImport->empty()) {
			return ['imported' => 0, 'pending' => 0];
		}

		$eBankAccount = BankAccount::model()
			->select(BankAccount::getSelection())
			->whereId($eImport['account'])
			->get();

		$periodsCovered = ImportLib::getCovered($eBankAccount, $eImport);
		$chained = self::getChained($periodsCovered, json_decode($eImport['raw'], TRUE));

		$fitids = array_keys(array_filter($eImport->getPending(), fn(array $entry) => (
			isset($chained[$entry['bookingDate']]) and
			ImportLib::getCovering($entry['bookingDate'], $periodsCovered, $chained[$entry['bookingDate']]) === NULL
		)));

		$imported = ($fitids === []) ? 0 : count($fitids) - count(self::importPending($eImport, $eStructure, $fitids));

		return ['imported' => $imported, 'pending' => self::remitChained($eImport)];

	}

	/**
	 * La seconde étape de importChained(), sous les verrous du geste : les mouvements d'un jour de bord qui ne
	 * sont ni une opération, quel que soit son statut, ni en attente ont été écartés à la lecture. Chacun se
	 * range comme le relevé déposé de nouveau le rangerait, sauf que rien ne s'importe : il quitte le compte de
	 * l'import qui le portait, puis il repasse à trancher sans nommer d'import sur un jour qu'aucun autre import
	 * que le relevé enchaîné ne couvre (CL-117, R-16i), et sinon cherche son équivalent hors du relevé enchaîné, se comptant avec
	 * l'import qui couvre son jour s'il le trouve (CL-118) et repassant à trancher sinon. Un mouvement ignoré à
	 * la main sous un import ne se distingue pas d'un mouvement écarté d'office, il repasse donc à trancher lui
	 * aussi (CL-119) ; celui qui l'a été sans import reste écarté.
	 */
	private static function remitChained(Import $eImport): int {

		Import::model()->beginTransaction();

		try {

			[$eBankAccount, $eImportLocked] = self::lockPending($eImport);

			if($eImportLocked->empty()) {
				Import::model()->commit();
				return 0;
			}

			$result = $eImportLocked['result'];

			// Un relevé lu avant la mise en attente des mouvements ne porte pas la clé
			$result['pending'] = $eImportLocked->getPending();

			$reading = json_decode($eImportLocked['raw'], TRUE);
			$periodsCovered = ImportLib::getCovered($eBankAccount, $eImportLocked);
			$chained = self::getChained($periodsCovered, $reading);
			$check = self::check($reading, $eBankAccount);

			$remitted = 0;

			// Relu sur un compte dont l'IBAN a changé depuis, le relevé serait refusé : rien ne se remet à trancher
			if($chained !== [] and $check['refusal'] === NULL) {

				$entries = array_filter(self::getEntries($check['statements'], $eImportLocked), fn(array $entry) => isset($chained[$entry['bookingDate']]));

				$fitidsCashflow = ($entries === []) ? [] : Cashflow::model()
					->whereAccount($eBankAccount)
					->whereFitid('IN', array_keys($entries))
					->getColumn('fitid');

				$missing = array_diff_key($entries, array_flip($fitidsCashflow), $result['pending'], $eImportLocked->getIgnored());

				$covered = [];

				foreach($missing as $fitid => $entry) {

					$day = $entry['bookingDate'];

					// Le relevé enchaîné d'abord : c'est contre lui que la lecture d'avant R-16g a écarté le mouvement
					$importsCovering = array_column(array_filter($periodsCovered, fn(array $period) => $period['from'] <= $day and $day <= $period['to']), 'import');

					$result['coveredBy'] = self::removeCovered($result['coveredBy'], $day, array_merge($chained[$day], $importsCovering));

					$importCovering = ImportLib::getCovering($day, $periodsCovered, $chained[$day]);

					if($importCovering === NULL) {
						$result['pending'][$fitid] = $entry + ['import' => NULL];
						$remitted++;
					} else {
						$covered[$fitid] = $entry + ['import' => $importCovering];
					}

				}

				// À la lecture, les opérations du relevé n'existaient pas encore : aucune n'est l'équivalent d'un de ses mouvements
				$importsExcluded = array_map(fn(array $imports) => array_merge($imports, [$eImportLocked['id']]), $chained);

				$equivalents = self::getEquivalents($covered, self::getCandidates($eBankAccount, $covered, $eImportLocked), $importsExcluded);

				foreach($covered as $fitid => $entry) {

					if($equivalents[$fitid] === NULL) {
						$result['pending'][$fitid] = $entry;
						$remitted++;
					} else {
						$result['coveredBy'] = self::addCovered($result['coveredBy'], $entry);
					}

				}

			}

			$result['chained'] = array_keys($chained);

			self::updatePending($eImportLocked, $result);

		} catch(\Throwable $exception) {
			Import::model()->rollBack();
			throw $exception;
		}

		Import::model()->commit();

		return $remitted;

	}

	/**
	 * Importe des mouvements en attente d'un relevé (R-16d). Chacun cherche de nouveau son équivalent au
	 * moment du geste, parmi les opérations et les mouvements en attente des autres relevés : un autre relevé,
	 * un OFX ou la synchronisation a pu l'écrire depuis la lecture, et l'importer ferait un doublon. Celui qui
	 * le trouve est écarté et compté comme à la lecture (CL-89). Comme à la lecture, seul un mouvement d'un jour
	 * qu'un autre import couvre cherche, et jamais chez un relevé enchaîné à son jour de bord (R-16g) : le geste
	 * rend ce que rendrait le même relevé déposé de nouveau.
	 *
	 * L'identifiant d'un mouvement en attente porte son import, et il quitte l'attente sous verrou au moment
	 * où il s'insère : `insertMultiple()` ne peut donc pas le trouver déjà pris. S'il le trouvait, il
	 * réécrirait l'ordre et la date d'une autre opération (R-16b).
	 *
	 * @return array<string, array> les mouvements écartés au geste parce que leur équivalent est apparu
	 */
	public static function importPending(Import $eImport, \structure\Structure $eStructure, array $fitids): array {

		Import::model()->beginTransaction();

		try {

			[$eBankAccount, $eImportLocked] = self::lockPending($eImport);

			if($eImportLocked->empty()) {
				Import::model()->commit();
				return [];
			}

			$result = $eImportLocked['result'];
			$entries = array_intersect_key($eImportLocked->getPending(), array_flip($fitids));

			$periodsCovered = ImportLib::getCovered($eBankAccount, $eImportLocked);
			$chained = self::getChained($periodsCovered, json_decode($eImportLocked['raw'], TRUE));

			$covered = array_filter($entries, fn(array $entry) => ImportLib::getCovering($entry['bookingDate'], $periodsCovered, $chained[$entry['bookingDate']] ?? []) !== NULL);

			$equivalents = self::getEquivalents($covered, self::getCandidates($eBankAccount, $covered, $eImportLocked), $chained) + array_fill_keys(array_keys($entries), NULL);

			$cThirdParty = \thirdParty\ThirdPartyLib::getAll(new \Search());
			$cCashflow = new \Collection();
			$matched = [];

			foreach($entries as $fitid => $entry) {

				unset($result['pending'][$fitid]);

				if($equivalents[$fitid] === NULL) {
					$cCashflow->append(self::getCashflow($entry, $eImportLocked, $eBankAccount, $cThirdParty));
				} else {
					$matched[$fitid] = $entry;
					$result['coveredBy'] = self::addCovered($result['coveredBy'], self::getEntryCovered($entry, $periodsCovered, $chained));
				}

			}

			$inserted = CashflowLib::insertMultiple($cCashflow);

			if($inserted['alreadyImported'] !== []) {
				throw new \NotExpectedAction('Import #'.$eImportLocked['id'].' pending movements already imported');
			}

			$result['imported'] = array_merge($result['imported'], $inserted['imported']);

			self::updatePending($eImportLocked, $result);

		} catch(\Throwable $exception) {
			Import::model()->rollBack();
			throw $exception;
		}

		Import::model()->commit();

		if($cCashflow->notEmpty()) {

			ImportLib::afterImport($eStructure, $eBankAccount, $cCashflow, $inserted['imported']);

			\preaccounting\SuggestionLib::calculateSuggestionsByStructure($eStructure, $eImport['id']);

		}

		return $matched;

	}

	/**
	 * Ignore des mouvements en attente d'un relevé (R-16d) : ils sont comptés avec les mouvements écartés, sous
	 * l'import qui couvre leur jour, ou à part quand aucun ne le couvre (R-16i).
	 */
	public static function ignorePending(Import $eImport, array $fitids): void {

		Import::model()->beginTransaction();

		try {

			[$eBankAccount, $eImportLocked] = self::lockPending($eImport);

			if($eImportLocked->empty()) {
				Import::model()->commit();
				return;
			}

			$result = $eImportLocked['result'];

			$periodsCovered = ImportLib::getCovered($eBankAccount, $eImportLocked);
			$chained = self::getChained($periodsCovered, json_decode($eImportLocked['raw'], TRUE));

			foreach(array_intersect_key($eImportLocked->getPending(), array_flip($fitids)) as $fitid => $entry) {

				unset($result['pending'][$fitid]);

				$entry = self::getEntryCovered($entry, $periodsCovered, $chained);

				if($entry['import'] === NULL) {
					$result['ignored'][$fitid] = $entry;
				} else {
					$result['coveredBy'] = self::addCovered($result['coveredBy'], $entry);
				}

			}

			self::updatePending($eImportLocked, $result);

		} catch(\Throwable $exception) {
			Import::model()->rollBack();
			throw $exception;
		}

		Import::model()->commit();

	}

	/**
	 * Un mouvement remis à trancher sans import (R-16i) prend celui qui couvre son jour au moment du geste : un
	 * OFX ou la synchronisation a pu le couvrir depuis, et c'est cet import qui ne doit plus se supprimer (R-22).
	 */
	private static function getEntryCovered(array $entry, array $periodsCovered, array $chained): array {

		if($entry['import'] !== NULL) {
			return $entry;
		}

		$day = $entry['bookingDate'];

		return ['import' => ImportLib::getCovering($day, $periodsCovered, $chained[$day] ?? [])] + $entry;

	}

	/**
	 * Le compte d'abord, l'import ensuite, dans l'ordre de write() : un geste sur un mouvement en attente
	 * s'écrit après un relevé ou une synchronisation en cours sur le même compte, et voit ce qu'ils ont
	 * écrit. L'import relu sous verrou est vide s'il a été supprimé entre l'affichage et le geste.
	 *
	 * @return array{BankAccount, Import}
	 */
	private static function lockPending(Import $eImport): array {

		$eBankAccount = BankAccount::model()
			->select(BankAccount::getSelection())
			->whereId($eImport['account'])
			->getForUpdate();

		$eImportLocked = Import::model()
			->select(['id', 'account', 'source', 'status', 'result', 'raw'])
			->whereId($eImport['id'])
			->whereSource(Import::PDF)
			->whereStatus('IN', [Import::FULL, Import::PARTIAL, Import::NONE])
			->getForUpdate();

		if($eBankAccount->empty()) {
			return [$eBankAccount, new Import()];
		}

		return [$eBankAccount, $eImportLocked];

	}

	private static function updatePending(Import $eImport, array $result): void {

		// Un relevé lu avant R-16i ne porte pas la clé
		$result['ignored'] ??= [];
		$result['coveredBy'] = self::sortCovered($result['coveredBy']);
		$result['covered'] = array_sum(array_column($result['coveredBy'], 'count'));

		$eImport['result'] = $result;
		$eImport['status'] = self::getStatus($result);

		Import::model()->update($eImport, $eImport->extracts(['result', 'status']));

	}

	/**
	 * Un relevé dont un mouvement attend est partiel, même s'il n'a encore rien importé : il couvre sa
	 * période (R-16c) et la chronologie le montre à trancher.
	 */
	private static function getStatus(array $result): string {

		if($result['imported'] === [] and $result['pending'] === []) {
			return Import::NONE;
		}

		if($result['coveredBy'] !== [] or $result['alreadyImported'] !== [] or $result['pending'] !== [] or $result['ignored'] !== []) {
			return Import::PARTIAL;
		}

		return Import::FULL;

	}

	/**
	 * Rattrape, une fois par jour, les relevés restés en cours que la file ne lira plus : leur tâche a
	 * échoué hors du consommateur, ou elle a disparu. Ils passent en lecture interrompue, comme au
	 * dernier essai (CL-34), sans repartir à la lecture : le redépôt est à l'utilisateur.
	 *
	 * Les bases se comptent en SQL brut : `connectDatabase()` migre la base qu'il ouvre, il n'est donc
	 * appelé que sur celles qui portent un relevé en cours.
	 */
	public static function rescue(): void {

		$database = \structure\Structure::model()->pdo();

		foreach(\structure\StructureLib::getDatabasesWithTable(Import::model()->getTable()) as $structureId => $base) {

			$reading = (int)$database->select('
				SELECT COUNT(*) FROM '.$database->api->field($base).'.'.$database->api->field(Import::model()->getTable()).'
				WHERE source = '.$database->api->quote(Import::PDF).' AND status = '.$database->api->quote(Import::PROCESSING).'
			')->fetchColumn();

			if($reading === 0) {
				continue;
			}

			$eStructure = \structure\StructureLib::getById($structureId);

			if($eStructure->empty()) {
				continue;
			}

			\structure\StructureLib::connectDatabase($eStructure);

			self::rescueStructure($eStructure);

		}

	}

	/**
	 * Une tâche en attente ou en cours lira son relevé ; les autres relevés en cours passent en lecture
	 * interrompue. `fail()` relit l'import sous verrou.
	 */
	public static function rescueStructure(\structure\Structure $eStructure): void {

		$cImport = Import::model()
			->select(['id', 'status', 'account'])
			->whereSource(Import::PDF)
			->whereStatus(Import::PROCESSING)
			->getCollection(index: 'id');

		if($cImport->empty()) {
			return;
		}

		$cTask = \queue\TaskLib::getByElements($eStructure['id'], self::TREAT, $cImport->getIds());

		foreach($cImport as $eImport) {

			if(
				$cTask->offsetExists($eImport['id']) and
				$cTask[$eImport['id']]['status'] !== \queue\Task::FAILED
			) {
				continue;
			}

			self::fail($eImport, $eStructure);

		}

	}

	private static function fail(Import $eImport, \structure\Structure $eStructure): void {

		self::write($eImport, $eStructure, NULL, Import::INTERRUPTED);

	}

	/**
	 * R-15b : un PDF qui porte un relevé par compte (compte courant, livret, épargne), chacun sous son IBAN
	 * ou son numéro de compte, ne garde que les relevés du compte choisi. Une banque qui n'imprime l'IBAN
	 * qu'en tête du document nomme chaque relevé par son numéro, que l'IBAN du compte contient. Un relevé
	 * qui ne nomme aucun compte ne dit pas à quel compte vont ses mouvements, et un seul relevé qui en nomme
	 * plusieurs les a peut-être mêlés : le PDF reste alors tel quel, et refusé pour plusieurs comptes (R-15).
	 */
	private static function keepAccountStatements(array $reading, BankAccount $eBankAccount): array {

		$ibanAccount = self::normalizeAccount($eBankAccount['iban'] ?? $eBankAccount['enableBankingIban']);

		if($ibanAccount === NULL or self::isIban($ibanAccount) === FALSE or count($reading['releves']) < 2) {
			return $reading;
		}

		$accounts = [];

		foreach($reading['releves'] as $position => $statement) {

			$iban = self::normalizeAccount($statement['iban']);

			// Une lecture d'avant R-15b ne porte pas de numéro par relevé
			$accounts[$position] = ($iban !== NULL and self::isIban($iban)) ? $iban : self::normalizeAccount($statement['compte'] ?? NULL);

			if($accounts[$position] === NULL) {
				return $reading;
			}

		}

		$statements = [];

		foreach($reading['releves'] as $position => $statement) {
			if(self::isAccountOf($accounts[$position], $ibanAccount)) {
				$statements[] = $statement;
			}
		}

		if($statements === [] or count($statements) === count($reading['releves'])) {
			return $reading;
		}

		return ['comptes' => [$ibanAccount], 'releves' => $statements] + $reading;

	}

	/**
	 * Un compte lu est celui de l'IBAN quand il est cet IBAN, ou le numéro de compte qu'il contient. Huit
	 * caractères au moins : un numéro de compte français en compte onze, et un fragment plus court se
	 * retrouverait dans l'IBAN d'un autre compte par hasard.
	 */
	private static function isAccountOf(string $account, string $ibanAccount): bool {

		if($account === $ibanAccount) {
			return TRUE;
		}

		return (
			self::isIbanShaped($account) === FALSE and
			strlen($account) >= 8 and
			str_contains($ibanAccount, $account)
		);

	}

	/**
	 * Un IBAN ou un numéro de compte sans espace ni séparateur, en majuscules ; NULL quand rien ne reste.
	 */
	private static function normalizeAccount(?string $account): ?string {

		if($account === NULL) {
			return NULL;
		}

		$account = mb_strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $account));

		return ($account === '') ? NULL : $account;

	}

	private static function isIbanShaped(string $account): bool {

		return preg_match('/^[A-Z]{2}[0-9]{2}[0-9A-Z]{10,30}$/', $account) === 1;

	}

	/**
	 * Un IBAN dont la clé de contrôle (ISO 13616, modulo 97) tombe juste. Le calcul se fait chiffre à
	 * chiffre : le nombre formé dépasse de loin ce qu'un entier tient.
	 */
	private static function isIban(string $account): bool {

		if(self::isIbanShaped($account) === FALSE) {
			return FALSE;
		}

		$remainder = 0;

		foreach(str_split(substr($account, 4).substr($account, 0, 4)) as $character) {

			$value = ctype_digit($character) ? $character : (string)(ord($character) - 55);

			foreach(str_split($value) as $digit) {
				$remainder = ($remainder * 10 + (int)$digit) % 97;
			}

		}

		return $remainder === 1;

	}

	/**
	 * Un montant lu en centimes entiers : un contrôle au centime ne se fait pas sur des flottants.
	 */
	private static function getCents(int|float|null $amount): ?int {

		return ($amount === NULL) ? NULL : (int)round($amount * 100);

	}

	private static function parseDate(?string $date): ?string {

		if($date === NULL or preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', trim($date), $match) === 0) {
			return NULL;
		}

		return checkdate((int)$match[2], (int)$match[3], (int)$match[1]) ? trim($date) : NULL;

	}

	/**
	 * La date d'opération d'un mouvement. Une date imprimée sans année (CL-22) prend celle de la période qui
	 * la contient ; une période à cheval sur deux années se départage par le mois.
	 */
	private static function parseMovementDate(string $date, string $from, string $to): ?string {

		$date = trim($date);

		if(preg_match('/^([0-9]{1,2})[\/.]([0-9]{1,2})$/', $date, $match) === 1) {

			foreach(array_unique([substr($from, 0, 4), substr($to, 0, 4)]) as $year) {

				$candidate = self::parseDate(sprintf('%s-%02d-%02d', $year, $match[2], $match[1]));

				if($candidate !== NULL and $candidate >= $from and $candidate <= $to) {
					return $candidate;
				}

			}

			return NULL;

		}

		// La lecture rend parfois le JJ/MM/AAAA du document tel quel
		return self::parseDate(self::expandShortYear($date, $from) ?? \main\CsvLib::formatDateField($date));

	}

	/**
	 * Une date imprimée avec l'année sur deux chiffres (05.01.26, 05/01/26, 05-01-26), que la lecture rend
	 * telle quelle, en AAAA-MM-JJ : le siècle se prend sur une date déjà sûre, `$reference`. NULL pour toute
	 * autre forme.
	 */
	private static function expandShortYear(string $date, string $reference): ?string {

		if(preg_match('/^([0-9]{1,2})([\/.-])([0-9]{1,2})\2([0-9]{2})$/', $date, $match) === 0) {
			return NULL;
		}

		return sprintf('%s%s-%02d-%02d', substr($reference, 0, 2), $match[4], $match[3], $match[1]);

	}

	/**
	 * La date de valeur, qui peut sortir de la période (une opération du 30 valorisée le 2) : sans année
	 * imprimée, elle prend l'année qui la rapproche le plus de la date d'opération.
	 */
	private static function parseValueDate(string $date, string $operation): ?string {

		$date = trim($date);

		if(preg_match('/^([0-9]{1,2})[\/.]([0-9]{1,2})$/', $date, $match) === 1) {

			$year = (int)substr($operation, 0, 4);
			$best = NULL;

			foreach([$year - 1, $year, $year + 1] as $candidateYear) {

				$candidate = self::parseDate(sprintf('%04d-%02d-%02d', $candidateYear, $match[2], $match[1]));

				if(
					$candidate !== NULL and
					($best === NULL or abs(strtotime($candidate) - strtotime($operation)) < abs(strtotime($best) - strtotime($operation)))
				) {
					$best = $candidate;
				}

			}

			return $best;

		}

		return self::parseDate(self::expandShortYear($date, $operation) ?? \main\CsvLib::formatDateField($date));

	}

}
?>
