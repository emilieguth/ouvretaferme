<?php
namespace financialYear;

/**
 * Reprise d'une comptabilité tenue par un cabinet, depuis la suite de ses FEC annuels : une méthode
 * par étape, appelée par le script `financialYear/configure/importFec`. Une étape refuse par
 * exception et rend son compte rendu par `$out`, pour servir aussi hors de la ligne de commande.
 *
 * L'écran d'import ne prend qu'un fichier à la fois et demande à l'utilisateur de trancher, pour
 * chaque exercice, le rattachement des journaux et des comptes que le cabinet nomme autrement que
 * le plan de OTF. Reprendre cinq exercices d'affilée par cet écran, c'est refaire cinq fois le même
 * arbitrage à la main. Ces étapes rejouent la chaîne du produit sans la contourner :
 * ImportLib::read(), create(), updateRuleValue(), validateRules(), treatImport(), en lisant le
 * rattachement dans un fichier JSON plutôt que dans un formulaire.
 *
 * Chaque étape reçoit ses paramètres sous les noms de la ligne de commande (`$arguments`), écrit
 * son journal ligne à ligne par `$out`, et n'écrit rien en base sans `$write`. Un refus lève une
 * exception qui le nomme, avant toute écriture.
 *
 * Le fichier de mapping (map=<chemin.json>) :
 *
 *   {
 *     "journaux":  {"<code FEC>": {"code": "<code OTF>", "name": "<libellé si création>"}},
 *     "paiements": {"<ModeRglt du FEC>": "<fqn d'une payment\\Method>"},
 *     "comptes":   {"<compte FEC>": "<classe du plan OTF>"}
 *   }
 *
 * `comptes` ne sert qu'aux cas que la résolution automatique ne couvre pas : ImportLib::findAccount()
 * s'arrête à trois caractères (ACCOUNT_MATCH_MIN_LENGTH), ce qui laisse sans réponse tout compte
 * dont le plan de OTF ne connaît que la racine à deux chiffres — 30, 34, 37, 58, 67, 70, 72. L'étape
 * d'import prolonge donc la même remontée d'un cran, en vérifiant chaque candidat par
 * AccountLabelLib::isFromClass(), le contrôle que treatImport() rejouera de son côté.
 */
class RepriseLib {

	const STEPS = ['enable', 'years', 'type', 'vat', 'journals', 'import', 'open', 'unopen', 'cancel', 'reopen', 'tiers', 'bank', 'duplicate', 'replay', 'withdraw', 'delete', 'unvalidate', 'status'];

	public static function run(string $step, \structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		if(in_array($step, self::STEPS, TRUE) === FALSE) {
			throw new \Exception('Étape inconnue : '.$step);
		}

		// Sans comptabilité, la base de la structure n'a aucune table comptable : seules l'activation
		// et l'empreinte de l'existant, prise avant elle, peuvent s'y jouer.
		if(in_array($step, ['enable', 'status'], TRUE) === FALSE and $eStructure->hasAccounting() === FALSE) {
			throw new \Exception('Comptabilité non activée sur la structure '.$eStructure['id'].' : step=enable d\'abord');
		}

		self::$step($eStructure, $arguments, $write, $out);

	}

	/**
	 * Connecte la base de la structure et pose ses exercices sur l'élément, du plus récent au plus
	 * ancien, comme l'écran les pose sur la structure connectée.
	 */
	public static function connect(\structure\Structure $eStructure): void {

		\structure\StructureLib::connectDatabase($eStructure);

		if($eStructure->hasAccounting()) {
			$eStructure['eFinancialYear'] = FinancialYear::model()
				->select(FinancialYear::getSelection())
				->sort(['startDate' => SORT_DESC])
				->get();
		} else {
			$eStructure['eFinancialYear'] = new FinancialYear();
		}

		\structure\Structure::setConnected($eStructure);

	}

	/**
	 * La reprise s'écrit sans auteur, comme un import que la structure dépose à l'écran et que la
	 * file traite ensuite (ImportLib::treatByTask()) : personne n'y est en ligne, donc les
	 * écritures, les exercices et le journal des événements portent createdBy / doneBy à NULL et
	 * le canal cron. L'utilisateur ne l'a pas fait, et lui attribuer les écritures l'affichait
	 * comme leur auteur dans leur détail (décidé le 28/09/2026).
	 *
	 * Il ne signe que ce qui exige un auteur et que l'écran lui aurait fait signer : l'import du
	 * fichier (financialYearImport.createdBy, non nullable), et le plan comptable d'un exercice qui
	 * repart du générique (account.createdBy, non nullable, cf. years()). Les fiches
	 * d'immobilisation reçoivent le leur de asset\CabinetImportLib::getUser().
	 */
	public static function getUser(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): \user\User {

		if(($arguments['user'] ?? NULL) === NULL) {

			if($write) {
				throw new \Exception('Paramètre user=<id> requis pour écrire');
			}

			return new \user\User();

		}

		$eUser = \user\User::model()
			->select(['id', 'firstName', 'lastName'])
			->whereId((int)$arguments['user'])
			->get();

		if($eUser->empty()) {
			throw new \Exception('Utilisateur '.$arguments['user'].' introuvable.');
		}

		if(\structure\MemberLib::isMember($eUser, $eStructure) === FALSE) {
			throw new \Exception('L\'utilisateur '.$eUser['id'].' n\'est pas membre de la structure.');
		}

		$out('Import signé par #'.$eUser['id'].' '.$eUser['firstName'].' '.$eUser['lastName'].', écritures et journal sans auteur');

		return $eUser;

	}

	public static function getMap(array $arguments): array {

		$path = $arguments['map'] ?? NULL;

		if($path === NULL) {
			return ['journaux' => [], 'paiements' => [], 'comptes' => []];
		}

		if(is_readable($path) === FALSE) {
			throw new \Exception('Mapping illisible : '.$path);
		}

		$map = json_decode(file_get_contents($path), TRUE);

		if(is_array($map) === FALSE) {
			throw new \Exception('Mapping JSON invalide : '.$path.' ('.json_last_error_msg().')');
		}

		return $map + ['journaux' => [], 'paiements' => [], 'comptes' => []];

	}

	/**
	 * Le compte du plan de chaque banque restée sans numéro, quand les à-nouveaux le désignent sans
	 * aucun doute (décidé le 2026-11-11). Sans lui, aucune écriture ne se crée depuis les opérations
	 * de la banque (OperationLib::createBankOperationFromCashflow()), et seul le livre journal le dit.
	 *
	 * Les candidats sont les sous-comptes 512 des à-nouveaux de l'exercice ouvert qu'aucune autre
	 * banque ne porte. Une banque n'en prend un que de deux façons :
	 * - connectée, quand son solde moins ses opérations depuis l'ouverture égale au centime les
	 *   à-nouveaux d'un seul candidat ;
	 * - non connectée, quand elle est la seule banque sans numéro et le candidat le seul.
	 * Partout ailleurs elle reste à paramétrer par la structure, et le mail de reprise le lui demande.
	 * Une connectée dont le solde ne tombe sur rien n'est pas désignée même s'il n'y a qu'un
	 * candidat : le solde la contredit.
	 */
	private static function bank(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		$eUser = self::getUser($eStructure, $arguments, $write, $out);

		if(\bank\BankAccountLib::acceptAccountNumber() === FALSE) {
			$out('Livre des recettes : aucune banque ne demande de numéro de compte.');
			return;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert.');
		}

		$cBankAccount = \bank\BankAccount::model()
			->select(['id', 'description', 'accountNumber', 'enableBankingBalance', 'enableBankingBalanceLastUpdate'])
			->whereStatus(\bank\BankAccount::ACTIVE)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		$incoherences = self::getBankIncoherences($eFinancialYear, $cBankAccount);

		foreach($incoherences as $incoherence) {
			$out('INCOHÉRENCE '.$incoherence);
		}

		$cBankAccountMissing = $cBankAccount->find(fn($eBankAccount) => $eBankAccount['accountNumber'] === NULL);

		if($cBankAccountMissing->empty()) {
			$out('Chaque banque porte son compte : rien à faire.');
			return;
		}

		$classesTaken = array_map(
			fn(string $accountNumber) => self::getBankClass($accountNumber),
			$cBankAccount->find(fn($eBankAccount) => $eBankAccount['accountNumber'] !== NULL)->getColumn('accountNumber')
		);

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'balance' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
			->group('accountLabel')
			->getCollection();

		$candidates = [];

		foreach($cOperation as $eOperation) {

			if(in_array(self::getBankClass($eOperation['accountLabel']), $classesTaken, TRUE) === FALSE) {
				$candidates[$eOperation['accountLabel']] = round($eOperation['balance'], 2);
			}

		}

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].', '.$cBankAccountMissing->count().' banque(s) sans numéro sur '.$cBankAccount->count());

		foreach($candidates as $label => $balance) {
			$out('  candidat '.$label.' à-nouveau '.self::money($balance));
		}

		$designations = [];

		foreach($cBankAccountMissing as $eBankAccount) {

			$prefix = '  banque #'.$eBankAccount['id'].' : ';

			if($eBankAccount['enableBankingBalance'] !== NULL and $eBankAccount['enableBankingBalanceLastUpdate'] !== NULL) {

				$balanceDate = substr($eBankAccount['enableBankingBalanceLastUpdate'], 0, 10);

				$eCashflow = \bank\Cashflow::model()
					->select(['movements' => new \Sql('SUM(amount)', 'float')])
					->whereAccount($eBankAccount)
					->whereStatus('!=', \bank\Cashflow::DELETED)
					->whereDate('>=', $eFinancialYear['startDate'])
					->whereDate('<=', $balanceDate)
					->get();

				$opening = round((float)$eBankAccount['enableBankingBalance'] - (float)$eCashflow['movements'], 2);
				$matches = array_keys(array_filter($candidates, fn(float $balance) => abs($balance - $opening) < 0.005));

				if(count($matches) === 1) {
					$designations[$eBankAccount['id']] = $matches[0];
					$out($prefix.$matches[0].', solde '.self::money((float)$eBankAccount['enableBankingBalance']).' au '.$balanceDate.' moins les opérations depuis l\'ouverture = '.self::money($opening));
				} else {
					$out($prefix.'à paramétrer par la structure, solde à l\'ouverture '.self::money($opening).' égal à '.count($matches).' candidat(s)');
				}

			} else if($cBankAccountMissing->count() === 1 and count($candidates) === 1) {
				$designations[$eBankAccount['id']] = array_key_first($candidates);
				$out($prefix.array_key_first($candidates).', seule banque sans numéro et seul candidat');
			} else {
				$out($prefix.'à paramétrer par la structure, non connectée, '.count($candidates).' candidat(s) pour '.$cBankAccountMissing->count().' banque(s)');
			}

		}

		// Deux banques sur le même sous-compte fusionneraient au grand livre : aucune des deux ne le prend.
		$counts = array_count_values($designations);
		$designations = array_filter($designations, fn(string $label) => $counts[$label] === 1);

		$out(count($designations).' banque(s) désignée(s), '.($cBankAccountMissing->count() - count($designations)).' à paramétrer par la structure : à écrire dans le mail de reprise');

		if($write === FALSE or $designations === []) {
			return;
		}

		\bank\BankAccount::model()->beginTransaction();

		foreach($designations as $bankAccountId => $label) {

			$eBankAccount = $cBankAccountMissing[$bankAccountId];
			$class = self::getBankClass($label);

			if(\account\AccountLib::askByClass($class, $eFinancialYear)->empty()) {

				$eAccountParent = \account\AccountLib::askByClass(\account\AccountSetting::BANK_ACCOUNT_CLASS, $eFinancialYear);

				$fw = new \FailWatch();

				$eAccount = new \account\Account();
				$eAccount->build(['financialYear', 'class', 'description'], [
					'financialYear' => $eFinancialYear['id'],
					'class' => $class,
					'description' => \bank\BankAccountUi::getAccountDescription($eBankAccount, $eAccountParent->notEmpty() ? $eAccountParent['description'] : NULL),
				]);

				$fw->validate();

				// account.createdBy n'est pas nullable : le compte créé porte l'utilisateur de la reprise.
				\user\ConnectionLib::setOnline($eUser);
				\account\AccountLib::create($eAccount);
				\user\ConnectionLib::setOnline(new \user\User());

				$out('  compte '.$class.' créé au plan');

			}

			$fw = new \FailWatch();

			$eBankAccount->build(['accountNumber'], ['accountNumber' => $class], new \PropertyList('update', 'reprise'));

			$fw->validate();

			\bank\BankAccountLib::update($eBankAccount, ['accountNumber']);

			$out('  banque #'.$bankAccountId.' rattachée au compte '.$class);

		}

		\bank\BankAccount::model()->commit();

	}

	/**
	 * Une banque qui porte déjà un numéro sans aucun à-nouveau sur ce compte, alors que les à-nouveaux
	 * de l'exercice ouvert portent une banque sur un sous-compte de 512 qu'aucune banque n'a. Le cabinet
	 * tenait la banque sur ce sous-compte, la banque de OTF écrit ses opérations sur le sien : la balance
	 * et le grand livre les séparent, et la banque perd son à-nouveau. Constat sur une reprise ISTEA :
	 * à-nouveau sur 51210000, banque connectée sur 512.
	 *
	 * Une banque sans numéro n'est pas jugée ici : step=bank la rattache ou la laisse à paramétrer.
	 * Un sous-compte orphelin sans banque numérotée privée d'à-nouveau n'est pas une incohérence : c'est
	 * un compte que la structure n'a pas connecté, ou celui d'une banque sans numéro.
	 *
	 * @return string[] une phrase par banque, vide si tout se tient
	 */
	public static function getBankIncoherences(FinancialYear $eFinancialYear, \Collection $cBankAccount): array {

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'balance' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
			->group('accountLabel')
			->getCollection();

		$openings = [];

		foreach($cOperation as $eOperation) {
			$class = self::getBankClass($eOperation['accountLabel']);
			$openings[$class] = round(($openings[$class] ?? 0.0) + $eOperation['balance'], 2);
		}

		$classesTaken = [];

		foreach($cBankAccount as $eBankAccount) {
			if($eBankAccount['accountNumber'] !== NULL) {
				$classesTaken[] = self::getBankClass($eBankAccount['accountNumber']);
			}
		}

		$orphans = array_filter(
			$openings,
			fn(float $balance, string $class) => (in_array($class, $classesTaken, TRUE) === FALSE and abs($balance) >= 0.005),
			ARRAY_FILTER_USE_BOTH
		);

		if($orphans === []) {
			return [];
		}

		$incoherences = [];

		foreach($cBankAccount as $eBankAccount) {

			if($eBankAccount['accountNumber'] === NULL) {
				continue;
			}

			$class = self::getBankClass($eBankAccount['accountNumber']);

			if(array_key_exists($class, $openings)) {
				continue;
			}

			$incoherences[] = 'banque #'.$eBankAccount['id'].' sur '.$eBankAccount['accountNumber'].' sans à-nouveau, à-nouveaux de banque sur '.implode(', ', array_map(fn(string $class, float $balance) => $class.' ('.self::money($balance).')', array_keys($orphans), $orphans)).' : la banque et ses écritures de l\'exercice passent sur ce compte, ou l\'à-nouveau sur celui de la banque';

		}

		return $incoherences;

	}

	/**
	 * La classe du plan d'un compte de banque : son numéro sans les zéros de fin, comme
	 * bank\FecAttachLib compare la banque au FEC (le cabinet écrit 51200000 ce que la banque déclare 512).
	 */
	private static function getBankClass(string $accountNumber): string {
		return str_pad(rtrim($accountNumber, '0'), mb_strlen(\account\AccountSetting::BANK_ACCOUNT_CLASS), '0');
	}

	/**
	 * Les exercices, les imports et le registre : ce que step=status montre d'une structure dont la
	 * comptabilité est activée.
	 */
	private static function statusAccounting(\Closure $out): void {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		$out(str_repeat('=', 78));

		foreach($cFinancialYear as $eFinancialYear) {

			$cOperation = \journal\Operation::model()
				->select([
					'count' => new \Sql('COUNT(*)', 'int'),
					'debit' => new \Sql('SUM(IF(type = "debit", amount, 0))', 'float'),
					'credit' => new \Sql('SUM(IF(type = "credit", amount, 0))', 'float'),
				])
				->whereFinancialYear($eFinancialYear)
				->get();

			$out(
				substr($eFinancialYear['startDate'], 0, 4).
				'  #'.str_pad((string)$eFinancialYear['id'], 3).
				' '.str_pad($eFinancialYear['status'], 6).
				' '.str_pad($eFinancialYear['accountingType'], 8).
				' '.str_pad((string)$cOperation['count'], 6, ' ', STR_PAD_LEFT).' écriture(s)'.
				'  débit '.str_pad(self::money($cOperation['debit']), 12, ' ', STR_PAD_LEFT).
				'  crédit '.str_pad(self::money($cOperation['credit']), 12, ' ', STR_PAD_LEFT).
				'  écart '.self::money(round((float)$cOperation['debit'] - (float)$cOperation['credit'], 2))
			);

		}

		$cImport = \financialYear\ImportLib::getAll();

		$out(str_repeat('-', 78));

		foreach($cImport as $eImport) {
			$out('import #'.str_pad((string)$eImport['id'], 3).' '.str_pad($eImport['filename'], 26).' '.str_pad($eImport['status'], 18).' '.$eImport['startDate'].' → '.$eImport['endDate']);
		}

		$cAsset = \asset\Asset::model()
			->select(['count' => new \Sql('COUNT(*)', 'int'), 'value' => new \Sql('SUM(value)', 'float'), 'amortization' => new \Sql('SUM(economicAmortization)', 'float')])
			->get();

		$out(str_repeat('-', 78));
		$out('immobilisations : '.$cAsset['count'].' fiche(s), brut '.self::money($cAsset['value']).', cumul repris '.self::money($cAsset['amortization']));

	}

	private static function money(?float $value): string {
		return number_format((float)$value, 2, ',', ' ');
	}

	/**
	 * L'exercice d'un millésime, qui est l'année de sa clôture : celle que porte le nom du FEC
	 * (`<SIREN>FEC<AAAAMMJJ>`) et que le kit suit. Un premier exercice court (du 01/07 au 31/12/2024)
	 * ne couvre pas le 30 juin de son millésime, d'où la recherche par la clôture et non par une date
	 * du milieu de l'année.
	 *
	 * Un changement de date de clôture donne deux exercices clos la même année (du 01/04/2024 au
	 * 31/03/2025, puis du 01/04/2025 au 31/12/2025) : le millésime ne désigne alors rien, et l'étape
	 * refuse en nommant les deux plutôt que d'en prendre un. `endDate` les départage.
	 */
	public static function getByClosingYear(string $year, ?string $endDate = NULL): FinancialYear {

		if($endDate !== NULL) {

			if(substr($endDate, 0, 4) !== $year) {
				throw new \Exception('endDate='.$endDate.' ne clôt pas le millésime '.$year);
			}

			// Même refus qu'en l'absence d'endDate : deux exercices identiques ne se départagent pas,
			// et en prendre un sans rien dire importerait dans l'un ce que le contrôle lit dans l'autre.
			$cFinancialYear = FinancialYear::model()
				->select(FinancialYear::getSelection())
				->whereEndDate($endDate)
				->sort(['id' => SORT_ASC])
				->getCollection();

		} else {

			$cFinancialYear = FinancialYear::model()
				->select(FinancialYear::getSelection())
				->where('endDate BETWEEN '.FinancialYear::model()->format($year.'-01-01').' AND '.FinancialYear::model()->format($year.'-12-31'))
				->sort(['endDate' => SORT_ASC])
				->getCollection();

		}

		if($cFinancialYear->count() > 1) {

			$periods = [];

			foreach($cFinancialYear as $eFinancialYear) {
				$periods[] = '#'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'];
			}

			if($endDate !== NULL) {
				throw new \Exception('Deux exercices identiques se clôturent le '.$endDate.' ('.implode(', ', $periods).') : à corriger avant la reprise');
			}

			throw new \Exception('Deux exercices se clôturent en '.$year.' ('.implode(', ', $periods).') : préciser endDate=<AAAA-MM-JJ>');

		}

		return $cFinancialYear->empty() ? new FinancialYear() : $cFinancialYear->first();

	}

	/**
	 * La clôture que porte le nom d'un FEC conforme à l'article A. 47 A-1 du LPF, même motif que
	 * `preaccounting\FecCheckLib`. NULL pour un nom hors norme : l'étape retombe sur le millésime.
	 */
	public static function getClosingDateFromName(string $path): ?string {

		if(preg_match('/^\d{9}FEC(\d{4})(\d{2})(\d{2})/i', basename($path), $match) !== 1) {
			return NULL;
		}

		return checkdate((int)$match[2], (int)$match[3], (int)$match[1]) ? $match[1].'-'.$match[2].'-'.$match[3] : NULL;

	}

	/**
	 * L'exercice où importer un FEC. La date du nom n'est la clôture que pour un FEC d'exercice clos :
	 * celui d'un exercice en cours porte sa date d'extraction, que le contrôle du nom ne fait que
	 * signaler. Elle ne désigne donc l'exercice que si un exercice se clôt ce jour-là, et l'étape
	 * retombe sinon sur le millésime.
	 */
	public static function getForFec(string $year, string $path, ?string $endDate): FinancialYear {

		if($endDate !== NULL) {
			return self::getByClosingYear($year, $endDate);
		}

		$closing = self::getClosingDateFromName($path);

		if(
			$closing !== NULL and
			substr($closing, 0, 4) === $year and
			FinancialYear::model()->whereEndDate($closing)->exists()
		) {
			return self::getByClosingYear($year, $closing);
		}

		return self::getByClosingYear($year);

	}

	/**
	 * Active la comptabilité d'une structure qui ne l'a jamais ouverte, comme le bouton de l'écran de
	 * découverte : ses tables comptables, ses journaux de départ, son cahier Stripe s'il y a lieu.
	 * Aucun exercice n'est créé, c'est le rôle de step=years.
	 */
	public static function enable(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		$out(str_repeat('=', 78));

		if($eStructure->hasAccounting()) {
			$out('Comptabilité déjà activée, rien à faire');
			return;
		}

		if($write === FALSE) {
			$out('Comptabilité à activer');
			return;
		}

		$fw = new \FailWatch();

		\company\CompanyLib::enableAccounting($eStructure);

		$fw->validate();

		$out('Comptabilité activée');

	}

	public static function years(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {


		$eUser = self::getUser($eStructure, $arguments, $write, $out);

		$years = array_filter(explode(',', (string)($arguments['years'] ?? '')));

		if($years === []) {
			throw new \Exception('Paramètre requis : years=2022,2023,…');
		}

		// Un premier exercice commence rarement un 1er janvier (chez une structure, FEC du 15/09/2024 au
		// 31/12/2025). startDate le fait commencer plus tôt, pour un seul millésime, et passe par
		// build() comme le reste : un début en cours de mois y est refusé (startDate.date).
		$startDate = $arguments['startDate'] ?? NULL;

		if($startDate !== NULL and count($years) > 1) {
			throw new \Exception('startDate ne vaut que pour un seul millésime : years=<AAAA>');
		}

		// Un exercice décalé finit hors du 31/12 (chez une structure, du 01/09/2022 au 31/08/2023). Le millésime
		// reste celui de l'année de fin, que les autres étapes retrouvent par getByClosingYear().
		$endDate = $arguments['endDate'] ?? NULL;

		if($endDate !== NULL and count($years) > 1) {
			throw new \Exception('endDate ne vaut que pour un seul millésime : years=<AAAA>');
		}

		$input = [
			'taxSystem' => $arguments['taxSystem'] ?? \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => $arguments['accountingType'] ?? \financialYear\FinancialYear::ACCRUAL,
			'plan' => $arguments['plan'] ?? \financialYear\FinancialYear::AGRICULTURAL,
			'legalCategory' => (int)($arguments['legalCategory'] ?? 1000),
			// gaecFormat.check ne l'exige que sous une catégorie juridique de GAEC, et l'ignore
			// partout ailleurs : le laisser nul est donc sans effet sur les autres formes, alors que
			// son absence refusait la création de tout exercice d'un GAEC.
			'gaecFormat' => $arguments['gaecFormat'] ?? NULL,
			'associates' => (int)($arguments['associates'] ?? 1),
		];

		$out(str_repeat('=', 78));

		foreach($years as $year) {

			$year = trim($year);

			$yearStart = $startDate ?? $year.'-01-01';
			$yearEnd = $endDate ?? $year.'-12-31';

			// La même période déjà là se saute ; une période qui en chevauche une autre se refuse,
			// sinon l'import du FEC tomberait dans un exercice aux mauvaises bornes et
			// isDateInFinancialYear() en écarterait les lignes hors période sans rien dire.
			$cFinancialYearOverlap = FinancialYear::model()
				->select(FinancialYear::getSelection())
				->where('startDate <= '.FinancialYear::model()->format($yearEnd).' AND endDate >= '.FinancialYear::model()->format($yearStart))
				->getCollection();

			if(
				$cFinancialYearOverlap->count() === 1 and
				$cFinancialYearOverlap->first()['startDate'] === $yearStart and
				$cFinancialYearOverlap->first()['endDate'] === $yearEnd
			) {
				$out($year.'  déjà présent (#'.$cFinancialYearOverlap->first()['id'].'), ignoré');
				continue;
			}

			if($cFinancialYearOverlap->notEmpty()) {

				$periods = [];

				foreach($cFinancialYearOverlap as $eFinancialYearOverlap) {
					$periods[] = '#'.$eFinancialYearOverlap['id'].' du '.$eFinancialYearOverlap['startDate'].' au '.$eFinancialYearOverlap['endDate'];
				}

				throw new \Exception('Le millésime '.$year.' du '.$yearStart.' au '.$yearEnd.' chevauche un exercice existant ('.implode(', ', $periods).')');

			}

			if($write === FALSE) {
				$out($year.'  à créer du '.$yearStart.' au '.$yearEnd.'  '.$input['taxSystem'].' / '.$input['accountingType'].' / '.$input['plan']);
				continue;
			}

			// Même chaîne qu'initializeFirst(). L'impôt n'est pas dans le FEC : l'exercice repris
			// reste sans valeur, et son prochain enregistrement au réel le demandera.
			$fw = new \FailWatch();

			$eFinancialYear = new \financialYear\FinancialYear();
			$eFinancialYear->build(array_values(array_diff(\financialYear\FinancialYearLib::getPropertiesCreate(), ['incomeTax'])), $input + [
				'startDate' => $yearStart,
				'endDate' => $yearEnd,
				'eStructure' => $eStructure,
			]);

			$fw->validate();

			// Le plan comptable d'un exercice se copie de celui d'un autre exercice, auteur compris,
			// sauf quand aucun n'a le même plan : AccountLib::duplicateForFinancialYear() repart
			// alors du générique, dont les comptes n'ont pas d'auteur, et account.createdBy n'est pas
			// nullable. L'utilisateur ne passe en ligne que pour ce cas, et le journal de la
			// création de cet exercice le porte donc aussi.
			$eFinancialYearReference = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

			if($eFinancialYearReference->empty()) {
				$eFinancialYearReference = \financialYear\FinancialYearLib::getAll()->first() ?? new \financialYear\FinancialYear();
			}

			$fromGeneric = ($eFinancialYearReference->empty() or $eFinancialYearReference['plan'] !== $eFinancialYear['plan']);

			if($fromGeneric) {
				\user\ConnectionLib::setOnline($eUser);
			}

			\financialYear\FinancialYearLib::create($eFinancialYear);

			if($fromGeneric) {
				\user\ConnectionLib::setOnline(new \user\User());
			}

			// Une date antérieure à la première ligne d'historique de hasVat se lit « non renseigné »,
			// donc sans TVA : un exercice repris qui commence avant elle porte la réponse de la
			// structure à son début, comme le premier exercice de l'onboarding. Une ligne tenant
			// jusqu'à la suivante, un exercice dont le début est déjà couvert n'écrit rien.
			\company\OnboardingLib::createHasVatHistoryForFirstFinancialYear($eStructure, $eFinancialYear);

			$out($year.'  créé #'.$eFinancialYear['id']);

		}

		return;

	}

	/**
	 * Le mode et le type de tenue ne se modifient que sur un exercice sans écriture
	 * (FinancialYearLib::getPropertiesUpdate()) : une écriture a été enregistrée sous un mode
	 * donné et rien ne la reprendrait. Basculer un exercice déjà importé suppose donc de le vider
	 * d'abord, ce que cette étape ne fait pas — elle échouerait, et c'est voulu.
	 */
	public static function type(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {


		self::getUser($eStructure, $arguments, $write, $out);

		$year = (string)($arguments['year'] ?? '');

		if($year === '') {
			throw new \Exception('Paramètre requis : year=<AAAA>');
		}

		$eFinancialYear = self::getByClosingYear($year, $arguments['endDate'] ?? NULL);

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ne couvre '.$year);
		}

		$out(str_repeat('=', 78));
		$out('Exercice #'.$eFinancialYear['id'].' '.$year.' : '.$eFinancialYear['accountingMode'].' / '.$eFinancialYear['accountingType']);

		// Les trois propriétés voyagent ensemble : les étapes accountingType.reelNormal et
		// accountingType.cashReceipts ne se prononcent que si taxSystem et accountingMode ont été
		// construits, et laisseraient passer n'importe quelle valeur si on ne postait que le type.
		$input = [
			'taxSystem' => $arguments['taxSystem'] ?? $eFinancialYear['taxSystem'],
			'accountingMode' => $arguments['accountingMode'] ?? $eFinancialYear['accountingMode'],
			'accountingType' => $arguments['accountingType'] ?? $eFinancialYear['accountingType'],
		];

		// L'impôt ne se construit que s'il est donné : incomeTax.required refuse au réel le NULL que
		// portent la plupart des exercices, et taxSystem le précède pour que ses étapes le lisent.
		$propertiesType = ['taxSystem', 'accountingMode', 'accountingType'];

		if(isset($arguments['incomeTax'])) {
			$input['incomeTax'] = $arguments['incomeTax'];
			array_splice($propertiesType, 1, 0, ['incomeTax']);
		}

		// unlink=1 vide d'abord l'exercice des écritures nées d'un rattachement bancaire, par le geste
		// « Supprimer les écritures » d'une opération bancaire (OperationLib::unlinkCashflow()) :
		// l'opération repasse en attente, à rattacher de nouveau dans la nouvelle tenue. Une écriture
		// saisie sans opération bancaire n'a pas d'équivalent à reproduire : elle arrête tout, sauf avec
		// alone=1, qui la supprime quand la structure a choisi de refaire sa saisie dans la nouvelle tenue.
		if(($arguments['unlink'] ?? '0') === '1') {
			self::deleteOperations($eFinancialYear, (($arguments['alone'] ?? '0') === '1'), FALSE, $write, $out, $year);
		}

		if($write === FALSE) {
			$out('  à passer en '.$input['accountingMode'].' / '.$input['accountingType']);
			return;
		}

		$fw = new \FailWatch();

		// getPropertiesUpdate() comme update() lisent ce compteur sur l'élément — c'est la page du
		// produit qui le pose d'ordinaire, et update() le lit sans garde.
		$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);

		// update() journalise les changements en comparant l'élément à son état d'avant : la page
		// du produit et l'API posent toutes deux cette copie, elle n'est pas facultative.
		$eFinancialYear['eOld'] = clone $eFinancialYear;

		// getPropertiesUpdate() rend une closure et non une liste : c'est l'élément qui décide de
		// ce qui reste modifiable, mode et type de tenue n'y figurant que sur un exercice vide.
		$properties = \financialYear\FinancialYearLib::getPropertiesUpdate()($eFinancialYear);

		foreach(['accountingMode', 'accountingType'] as $property) {

			if(in_array($property, $properties, TRUE) === FALSE) {
				throw new \Exception($property.' n\'est pas modifiable sur cet exercice : le vider de ses écritures d\'abord.');
			}

		}

		// On ne construit que ces propriétés, dans cet ordre : build() pose à NULL toute
		// propriété listée qu'il ne trouve pas dans l'entrée, et legalCategory — modifiable, mais
		// hors sujet ici — ferait alors échouer son propre contrôle.
		$eFinancialYear->build($propertiesType, $input);

		$fw->validate();

		\financialYear\FinancialYearLib::update($eFinancialYear, $propertiesType);

		$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		$out('  devenu '.$eFinancialYear['taxSystem'].' / '.($eFinancialYear['incomeTax'] ?? 'impôt non renseigné').' / '.$eFinancialYear['accountingMode'].' / '.$eFinancialYear['accountingType']);

		return;

	}

	/**
	 * Le régime et la fréquence de TVA ne se posent plus sur un exercice clos (acceptUpdateVat()),
	 * et l'import clôt l'exercice qu'il reprend : ils se posent donc entre la création et l'import,
	 * par la chaîne de l'écran (financialYear/index.p.php, doUpdateVat). Le FEC ne les porte pas.
	 */
	public static function vat(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {


		self::getUser($eStructure, $arguments, $write, $out);

		$years = array_filter(explode(',', (string)($arguments['years'] ?? '')));

		if($years === [] or isset($arguments['vatSystem'], $arguments['vatFrequency']) === FALSE) {
			throw new \Exception('Paramètres requis : years=2022,2023,… vatSystem=<régime> vatFrequency=<fréquence>');
		}

		$properties = ['vatSystem', 'vatFrequency', 'vatOptionFinancialYear', 'vatOptionDate'];

		$out(str_repeat('=', 78));

		foreach($years as $year) {

			$year = trim($year);

			$eFinancialYear = self::getByClosingYear($year, $arguments['endDate'] ?? NULL);

			if($eFinancialYear->empty()) {
				$out($year.'  aucun exercice (step=years le crée)');
				continue;
			}

			$eFinancialYear['eOld'] = clone $eFinancialYear;
			$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);

			// Un exercice que la structure a créé elle-même avant la date de son assujettissement ne porte aucune
			// réponse : hasVat=1 la pose sur ses dates, par l'écriture de la porte de l'assujettissement
			// (financialYear/hasVat.p.php), et jamais sur un exercice qui en porte déjà une.
			if(
				($arguments['hasVat'] ?? NULL) === '1' and
				\financialYear\FinancialYearLib::isHasVatMissing($eStructure, $eFinancialYear)
			) {

				if($write === FALSE) {
					$out($year.'  #'.$eFinancialYear['id'].'  redevable de la TVA à poser du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'].', puis à passer en '.$arguments['vatSystem'].' / '.$arguments['vatFrequency']);
					continue;
				}

				// Copie : la ligne mémorisée de la structure garde sa réponse courante, seule la période la reçoit.
				$eConfiguration = clone $eStructure->conf();
				$eConfiguration['hasVatOld'] = $eConfiguration['hasVat'];
				$eConfiguration['hasVat'] = TRUE;

				\structure\ConfigurationLib::updateHasVatForPeriod($eConfiguration, $eFinancialYear['startDate'], $eFinancialYear['endDate']);

				$out($year.'  #'.$eFinancialYear['id'].'  redevable de la TVA du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate']);

			}

			\financialYear\FinancialYearLib::prepareForVatSettings($eStructure, $eFinancialYear);

			if($eFinancialYear['vatSystem'] === $arguments['vatSystem'] and $eFinancialYear['vatFrequency'] === $arguments['vatFrequency']) {
				$out($year.'  #'.$eFinancialYear['id'].'  déjà en '.$eFinancialYear['vatSystem'].' / '.$eFinancialYear['vatFrequency']);
				continue;
			}

			if($eFinancialYear->acceptUpdateVat() === FALSE) {
				throw new \Exception($year.' : la TVA de l\'exercice #'.$eFinancialYear['id'].' ne se modifie pas (non assujetti, clos ou déjà déclaré)');
			}

			$fw = new \FailWatch();

			$eFinancialYear->build($properties, $arguments);

			$fw->validate();

			if($write) {
				\financialYear\FinancialYearLib::update($eFinancialYear, $properties);
			}

			$out($year.'  #'.$eFinancialYear['id'].'  '.($write ? 'passé' : 'à passer').' en '.$eFinancialYear['vatSystem'].' / '.$eFinancialYear['vatFrequency']);

		}

		return;

	}

	public static function journals(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {


		self::getUser($eStructure, $arguments, $write, $out);

		$map = self::getMap($arguments);

		$out(str_repeat('=', 78));

		// En simulation rien n'est créé, donc quatre codes du FEC envoyés vers un même journal
		// absent l'annonceraient quatre fois « à créer », alors que l'écriture n'en crée qu'un.
		$announced = [];

		foreach($map['journaux'] as $fecCode => $target) {

			$code = is_array($target) ? ($target['code'] ?? '') : (string)$target;
			$name = is_array($target) ? ($target['name'] ?? $code) : $code;
			$isReversable = is_array($target) ? (bool)($target['isReversable'] ?? FALSE) : FALSE;

			if(isset($announced[$code])) {
				$out(str_pad((string)$fecCode, 4).'→ '.$code.'  même journal, à créer ci-dessus');
				continue;
			}

			// Pas askByCode() : il lit le cache de deferred(), que create() n'invalide pas, et deux
			// codes du FEC envoyés vers un même journal à créer tombaient sur UNIQUE(code).
			$eJournalCode = \journal\JournalCode::model()
				->select(\journal\JournalCode::getSelection())
				->whereCode($code)
				->get();

			// Un exercice passé au livre des recettes masque tous les journaux sauf ACH, VEN et OD
			// (FinancialYearLib::update()), et le retour en comptabilité ne les réaffiche pas : un
			// journal qui reçoit la reprise resterait absent du livre-journal (4427, STK et ODB).
			if($eJournalCode->notEmpty() and $eJournalCode['isDisplayed'] === FALSE) {

				if($write) {

					$fw = new \FailWatch();

					$eJournalCode->build(['isDisplayed'], ['isDisplayed' => TRUE]);

					$fw->validate();

					\journal\JournalCodeLib::update($eJournalCode, ['isDisplayed']);

					\securing\LogLib::createByValues(\securing\LogSetting::EVENT_JOURNAL_CODE_UPDATE, ['journalCode' => $eJournalCode, 'properties' => ['isDisplayed']]);

				}

				$out(str_pad((string)$fecCode, 4).'→ '.$code.'  déjà présent (#'.$eJournalCode['id'].'), masqué, '.($write ? 'réaffiché' : 'à réafficher'));
				continue;

			}

			if($eJournalCode->notEmpty()) {
				$out(str_pad((string)$fecCode, 4).'→ '.$code.'  déjà présent (#'.$eJournalCode['id'].($eJournalCode['isReversable'] ? ', extournable' : '').')');
				continue;
			}

			if($write === FALSE) {
				$announced[$code] = TRUE;
				$out(str_pad((string)$fecCode, 4).'→ '.$code.'  à créer  « '.$name.' »'.($isReversable ? ', extournable' : ''));
				continue;
			}

			$fw = new \FailWatch();

			$eJournalCode = new \journal\JournalCode();
			// build() pose à FALSE un booléen absent de l'entrée, sans égard au défaut du schéma : le
			// journal naîtrait masqué, et ses écritures absentes des onglets du livre-journal.
			$eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => $code, 'name' => $name, 'isReversable' => $isReversable, 'isDisplayed' => TRUE]);

			$fw->validate();

			\journal\JournalCodeLib::create($eJournalCode);

			$out(str_pad((string)$fecCode, 4).'→ '.$code.'  créé #'.$eJournalCode['id'].($isReversable ? ', extournable' : ''));

		}

		return;

	}

	public static function import(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {



		$path = $arguments['fec'] ?? NULL;
		$year = (string)($arguments['year'] ?? '');
		$financialYearStatus = ($arguments['status'] ?? 'closed') === 'open'
			? \financialYear\Import::OPEN
			: \financialYear\Import::CLOSED;

		if($path === NULL or $year === '') {
			throw new \Exception('Paramètres requis : fec, year');
		}

		if(is_readable($path) === FALSE) {
			throw new \Exception('FEC illisible : '.$path);
		}

		$eUser = self::getUser($eStructure, $arguments, $write, $out);
		$map = self::getMap($arguments);

		$eFinancialYear = self::getForFec($year, $path, $arguments['endDate'] ?? NULL);

		if($eFinancialYear->empty()) {

			if($write === FALSE) {
				$out('Aucun exercice ne couvre '.$year.' pour l\'instant (step=years le crée).');
				return;
			}

			throw new \Exception('Aucun exercice ne couvre '.$year.' : lancer step=years d\'abord.');

		}

		// L'exercice de référence de la structure connectée commande le plan comptable que
		// treatImport() consultera. Sans ce recalage, un import sur 2022 résoudrait ses comptes
		// dans le plan de 2026.
		$eStructure['eFinancialYear'] = $eFinancialYear;
		\structure\Structure::setConnected($eStructure);

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate']);
		$out(str_repeat('=', 78));

		if($write === FALSE) {
			$out('DRY-RUN : l\'import ne peut pas être simulé, ImportLib::create() écrit avant de');
			$out('rendre la main. Relancer avec write=1.');
			return;
		}

		// ImportLib::read() est la lecture de l'écran d'import : le fichier passe par les mêmes
		// contrôles (format, fichier de OTF, exercice, doublon, dates hors de l'exercice, total ou
		// à-nouveaux déséquilibrés) et l'import en sort avec ses règles extraites, prêt à être enregistré.
		$eImport = new \financialYear\Import([
			'createdBy' => $eUser,
		]);

		$problems = \financialYear\ImportLib::read($eStructure, $eImport, basename($path), file_get_contents($path));

		if($problems !== []) {

			foreach($problems as $code => $problem) {
				$out('  refusé : '.$code.' ('.$problem['count'].')');
			}

			return;

		}

		if($eImport['financialYear']->empty() or $eImport['financialYear']->is($eFinancialYear) === FALSE) {
			$out('  refusé : le fichier ne commence pas sur l\'exercice #'.$eFinancialYear['id']);
			return;
		}

		$fw = new \FailWatch();

		$eImport->build(['financialYearStatus'], ['financialYearStatus' => $financialYearStatus]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('La balance du fichier n\'est pas équilibrée, l\'exercice ne peut pas être clôturé (status=open pour l\'ouvrir).'));

		// Un exercice qui porte déjà des à-nouveaux les recevrait une seconde fois : treatImport()
		// n'écarte ou ne remplace ceux du fichier que si openingAction le dit. Le choix se pose
		// par la même règle que l'écran (ImportLib::isOpeningReplaceable(), que getLotContext()
		// lit pour hasOpeningQuestion) : seule une ouverture calculée par OTF et encore
		// supprimable se remplace. Ailleurs,
		// deleteOpening() n'aurait rien à retirer et « remplacer » ajouterait les à-nouveaux du
		// fichier à ceux en place : l'écran écarte alors ceux du fichier sans demander, la reprise
		// aussi.
		if($eImport['warningOpening'] === TRUE) {

			$opening = $arguments['opening'] ?? NULL;

			if(\financialYear\ImportLib::isOpeningReplaceable($eFinancialYear)) {

				if($opening === NULL) {
					throw new \Exception('L\'exercice #'.$eFinancialYear['id'].' porte une ouverture calculée par OTF : préciser opening=skip (garder ses à-nouveaux) ou opening=replace (prendre ceux du fichier).');
				}

				$fw = new \FailWatch();

				$eImport->build(['openingAction'], ['openingAction' => $opening]);

				$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('opening= attend skip ou replace.'));

			} else {

				if($opening === \financialYear\Import::REPLACE) {
					throw new \Exception('L\'exercice #'.$eFinancialYear['id'].' porte des à-nouveaux que OTF ne peut pas retirer (ouverture saisie à la main, exercice clos ou ligne numérotée) : seul opening=skip est possible.');
				}

				$eImport['openingAction'] = \financialYear\Import::SKIP;

			}

			$out('  à-nouveaux du fichier : '.($eImport['openingAction'] === \financialYear\Import::SKIP ? 'écartés, ceux de OTF restent' : 'remplacent ceux de OTF'));

		}

		\financialYear\ImportLib::create($eImport);

		$out('Import #'.$eImport['id'].' créé · '.$eImport['filename'].' · '.$eImport['startDate'].' → '.$eImport['endDate']);

		// L'avertissement se lève dès la création et treatImport() ressort aussitôt tant qu'il
		// n'est pas tranché : le confirmer après le premier passage laisserait `rules` vide, faute
		// d'avoir jamais été extraites. Celui des à-nouveaux est déjà tranché par openingAction.
		// L'écart de reprise d'amortissement est attendu tant que le registre des immobilisations
		// n'est pas saisi : il ne se lève qu'au dernier exercice, celui sur lequel les fiches sont
		// reprises. Le confirmer ici ne masque rien, le contrôle final le rejoue.
		if($eImport['warningResume'] === TRUE and $eImport['warningResumeAction'] === NULL) {
			\financialYear\ImportLib::confirmWarningResume($eImport, TRUE);
			$out('  écart de reprise d\'amortissement : confirmé');
		}

		$eImport = \financialYear\ImportLib::getById($eImport['id']);

		// read() a extrait les règles : validateRules() rend l'import à la file quand toutes ont
		// une réponse, et le laisse sinon en attente du mapping, qui répond là où l'écran
		// interroge l'utilisateur.
		\financialYear\ImportLib::validateRules($eImport);

		$eImport = \financialYear\ImportLib::getById($eImport['id']);

		\financialYear\ImportLib::treatImport($eStructure, $eImport);

		$eImport = \financialYear\ImportLib::getById($eImport['id']);

		if($eImport['status'] === \financialYear\Import::DONE) {
			$out('Import terminé sans arbitrage.');
			return;
		}

		// --- rattachement des journaux

		$cJournalCode = \journal\JournalCodeLib::deferred();

		foreach($eImport['rules']['journaux'] as $fecCode => $rule) {

			if(count($rule['journalCode']) > 0) {
				continue;
			}

			$target = $map['journaux'][$fecCode] ?? NULL;
			$code = is_array($target) ? ($target['code'] ?? NULL) : $target;

			if($code === NULL) {
				$out('  journal '.$fecCode.' « '.$rule['label'].' » sans correspondance dans le mapping');
				continue;
			}

			$eJournalCode = \journal\JournalCodeLib::askByCode($code);

			if($eJournalCode->empty()) {
				$out('  journal '.$fecCode.' → '.$code.' : ce code n\'existe pas dans la structure');
				continue;
			}

			\financialYear\ImportLib::updateRuleValue($eImport, [
				'type' => 'journaux',
				'key' => $fecCode,
				'value' => $eJournalCode['id'],
			]);

			$out('  journal '.str_pad((string)$fecCode, 4).'« '.str_pad(mb_substr($rule['label'], 0, 24), 24).' » → '.$code);

		}

		// --- rattachement des comptes

		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$resolve = function(string $account) use ($cAccount, $map): ?string {

			if(isset($map['comptes'][$account])) {
				return $map['comptes'][$account];
			}

			// Même remontée que findAccount(), poursuivie jusqu'à deux caractères. Le candidat
			// n'est retenu que s'il passe isFromClass(), que treatImport() rejouera : un compte
			// choisi hors de sa branche ferait lever une exception au moment d'écrire.
			for($length = mb_strlen($account); $length >= 2; $length--) {

				$class = mb_substr($account, 0, $length);
				$eAccount = $cAccount->find(fn($e) => $e['class'] === $class, limit: 1, default: new \account\Account());

				if($eAccount->notEmpty() and \account\AccountLabelLib::isFromClass($account, $eAccount['class'])) {
					return $eAccount['class'];
				}

			}

			return NULL;

		};

		foreach($eImport['rules']['comptes'] as $fecAccount => $rule) {

			if($rule['account'] !== NULL) {
				continue;
			}

			$class = $resolve((string)$fecAccount);

			if($class === NULL) {
				$out('  compte '.$fecAccount.' « '.$rule['label'].' » sans correspondance');
				continue;
			}

			\financialYear\ImportLib::updateRuleValue($eImport, [
				'type' => 'comptes',
				'key' => $fecAccount,
				'value' => $class,
			]);

			$out('  compte  '.$fecAccount.' « '.str_pad(mb_substr($rule['label'], 0, 24), 24).' » → '.$class);

		}

		// --- rattachement des modes de règlement

		$cMethod = \payment\MethodLib::getByStructure($eStructure, FALSE);

		foreach($eImport['rules']['paiements'] as $fecMode => $rule) {

			if(count($rule['payment']) > 0) {
				continue;
			}

			$fqn = $map['paiements'][$fecMode] ?? NULL;

			if($fqn === NULL) {
				$out('  règlement '.$fecMode.' sans correspondance dans le mapping');
				continue;
			}

			$eMethod = $cMethod->find(fn($e) => $e['fqn'] === $fqn, limit: 1, default: new \payment\Method());

			if($eMethod->empty()) {
				$out('  règlement '.$fecMode.' → '.$fqn.' : mode de paiement introuvable');
				continue;
			}

			\financialYear\ImportLib::updateRuleValue($eImport, [
				'type' => 'paiements',
				'key' => $fecMode,
				'value' => $eMethod['id'],
			]);

			$out('  règlement '.str_pad((string)$fecMode, 10).' → '.$fqn);

		}

		// --- traitement

		$eImport = \financialYear\ImportLib::getById($eImport['id']);

		\financialYear\ImportLib::validateRules($eImport);

		$eImport = \financialYear\ImportLib::getById($eImport['id']);

		\financialYear\ImportLib::treatImport($eStructure, $eImport);

		$eImport = \financialYear\ImportLib::getById($eImport['id']);

		$out(str_repeat('-', 78));
		$out('Statut : '.$eImport['status']);

		if($eImport['status'] !== \financialYear\Import::DONE) {

			foreach(['journaux', 'comptes', 'paiements'] as $type) {

				foreach($eImport['rules'][$type] as $key => $rule) {

					$missing = match($type) {
						'journaux' => count($rule['journalCode']) === 0,
						'paiements' => count($rule['payment']) === 0,
						default => $rule['account'] === NULL,
					};

					if($missing) {
						$out('  reste à trancher : '.$type.' '.$key.' « '.$rule['label'].' »');
					}

				}

			}

		}

		return;

	}

	/**
	 * L'exercice qui suit le dernier FEC repris n'a rien reçu du cabinet : ses à-nouveaux, le
	 * résultat à affecter et les extournes viennent de l'ouverture du produit, la même que celle
	 * de l'écran (FinancialYearLib::openFinancialYear()). Elle exige l'exercice précédent clos :
	 * c'est ce que status=closed à l'import pose, sans rejouer une clôture dont les écritures
	 * (dotations, rattachements, stocks) sont déjà dans le FEC.
	 */
	public static function open(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {


		$eUser = self::getUser($eStructure, $arguments, $write, $out);

		$year = (string)($arguments['year'] ?? '');

		if($year === '') {
			throw new \Exception('Paramètre requis : year=<AAAA>');
		}

		$eFinancialYear = self::getByClosingYear($year, $arguments['endDate'] ?? NULL);

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ne couvre '.$year);
		}

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$eStructure['eFinancialYear'] = $eFinancialYear;
		\structure\Structure::setConnected($eStructure);

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate']);
		$out(str_repeat('=', 78));

		// À blanc, l'exercice précédent n'existe souvent pas encore : la simulation le dit sans
		// interrompre l'enchaînement, l'écriture l'exige.
		if($eFinancialYearPrevious->empty()) {

			if($write === FALSE) {
				$out('  aucun exercice ne précède '.$year.' pour l\'instant : l\'ouverture se simule après l\'import.');
				return;
			}

			throw new \Exception('Aucun exercice ne précède '.$year.' : rien à reporter.');

		}

		// Avant acceptOpen(), qui admet l'ouverture qui suit un livre au passage au réel : celle-là attend le solde
		// des comptes bancaires et la durée restante des biens, que seul l'écran recueille.
		if($eFinancialYearPrevious->isCashReceipts()) {
			throw new \Exception('L\'exercice précédent (#'.$eFinancialYearPrevious['id'].') est au livre des recettes : il n\'a pas de bilan à reporter, '.$year.' s\'ouvre par un bilan d\'ouverture.');
		}

		if($eFinancialYear->acceptOpen() === FALSE) {

			if($eFinancialYear->hasOpeningBalance()) {
				throw new \Exception('L\'exercice '.$year.' porte déjà un bilan d\'ouverture.');
			} else {
				throw new \Exception('L\'exercice précédent (#'.$eFinancialYearPrevious['id'].') n\'est pas clos : importer son FEC avec status=closed.');
			}

		}

		// Les journaux extournables se nomment par leur code, comme l'écran les coche : ne sont
		// contre-passées que les écritures des journaux cités, et ils doivent être extournables.
		$journalCodes = [];

		foreach(array_filter(explode(',', (string)($arguments['journals'] ?? ''))) as $code) {

			$eJournalCode = \journal\JournalCode::model()
				->select(\journal\JournalCode::getSelection())
				->whereCode(trim($code))
				->get();

			if($eJournalCode->empty() or $eJournalCode['isReversable'] === FALSE) {
				throw new \Exception('Journal '.$code.' introuvable ou non extournable.');
			}

			$journalCodes[] = (string)$eJournalCode['id'];

		}

		$cOperation = \financialYear\OpeningLib::getRetainedEarnings($eFinancialYearPrevious, $eFinancialYear, '');
		$cOperationResult = \financialYear\OpeningLib::getResultOperation($eFinancialYearPrevious, $eFinancialYear, '', '');
		$summary = \financialYear\OpeningLib::summarizeOpening($cOperation, $cOperationResult);

		[$cJournalCode, $ccOperationReversed] = \financialYear\OpeningLib::getReversableData($eFinancialYearPrevious, $eFinancialYear, '');

		$out('  à-nouveaux : '.count($cOperation).' ligne(s), débit '.self::money($summary['debit'] ?? 0).', crédit '.self::money($summary['credit'] ?? 0).($summary['isBalanced'] ? ', équilibrés' : ', DÉSÉQUILIBRÉS'));
		$out('  résultat '.substr($eFinancialYearPrevious['startDate'], 0, 4).' : '.self::money(\overview\IncomeStatementLib::computeResult($eFinancialYearPrevious)).' ('.count($cOperationResult).' ligne(s))');

		foreach($cJournalCode as $eJournalCode) {
			$nReversed = $ccOperationReversed->offsetExists($eJournalCode['id']) ? count($ccOperationReversed[$eJournalCode['id']]) : 0;
			$out('  journal '.$eJournalCode['code'].' extournable : '.$nReversed.' ligne(s)'.(in_array((string)$eJournalCode['id'], $journalCodes) ? ', contre-passées' : ', ignorées (absent de journals=)'));
		}

		if($write === FALSE) {
			$out('DRY-RUN : relancer avec write=1 pour écrire l\'ouverture.');
			return;
		}

		$fw = new \FailWatch();

		\financialYear\FinancialYearLib::openFinancialYear($eFinancialYear, $journalCodes);

		$fw->validate();

		\financialYear\DocumentLib::regenerateAll($eStructure, $eFinancialYear, [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED]);

		$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		$out('Ouverture écrite : exercice '.$eFinancialYear['status'].', bilan d\'ouverture '.($eFinancialYear['hasOpeningBalance'] ? 'posé' : 'absent').', PDF d\'ouverture mis en file.');

		return;

	}

	/**
	 * Le FEC d'un exercice que OTF a déjà ouvert porte ses propres à-nouveaux, et le cabinet y
	 * affecte le résultat à sa façon (une structure solde ses comptes de l'exploitant vers le capital
	 * individuel 1012, là où l'ouverture de OTF crédite le 108). Garder les deux doublerait le
	 * bilan d'ouverture ; garder celui de OTF ferait mentir le fichier. L'ouverture est donc
	 * retirée avant l'import, et le FEC en apporte une autre.
	 *
	 * Le produit n'offre pas ce geste : Operation::acceptWrite() refuse toute écriture d'à-nouveau,
	 * et c'est voulu pour un exercice tenu dans OTF. Ce retrait ne se justifie que sur un exercice
	 * qui ne porte rien d'autre que son ouverture, ce que l'étape vérifie avant d'écrire.
	 */
	public static function unopen(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {


		self::getUser($eStructure, $arguments, $write, $out);

		$year = (string)($arguments['year'] ?? '');

		if($year === '') {
			throw new \Exception('Paramètre requis : year=<AAAA>');
		}

		$eFinancialYear = self::getByClosingYear($year, $arguments['endDate'] ?? NULL);

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ne couvre '.$year);
		}

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'].' · '.$eFinancialYear['status']);
		$out(str_repeat('=', 78));

		if($eFinancialYear->isClosed()) {
			throw new \Exception('L\'exercice '.$year.' est clos : son ouverture ne se retire pas.');
		}

		$cOperation = \journal\Operation::model()
			->select(['id', 'hash', 'date', 'isOpening', 'accountLabel', 'amount', 'type', 'number'])
			->whereFinancialYear($eFinancialYear)
			->getCollection();

		$cOperationOpening = $cOperation->find(fn($e) => str_ends_with($e['hash'], \journal\JournalSetting::HASH_LETTER_RETAINED));
		$cOperationOther = $cOperation->find(fn($e) => str_ends_with($e['hash'], \journal\JournalSetting::HASH_LETTER_RETAINED) === FALSE);

		$out('  écritures d\'ouverture : '.$cOperationOpening->count().' ligne(s)');
		$out('  autres écritures       : '.$cOperationOther->count().' ligne(s)');

		if($cOperationOther->notEmpty()) {
			throw new \Exception('L\'exercice '.$year.' porte '.$cOperationOther->count().' écriture(s) hors ouverture : rien n\'est retiré.');
		}

		if($cOperationOpening->notEmpty() and $cOperationOpening->find(fn($e) => $e['date'] !== $eFinancialYear['startDate'])->notEmpty()) {
			throw new \Exception('Une écriture d\'ouverture n\'est pas datée du '.$eFinancialYear['startDate'].' : rien n\'est retiré.');
		}

		if($cOperationOpening->find(fn($e) => $e['number'] !== NULL)->notEmpty()) {
			throw new \Exception('L\'ouverture de '.$year.' porte des écritures validées : rien n\'est retiré.');
		}

		$hashes = array_values(array_unique($cOperationOpening->getColumn('hash')));

		foreach($hashes as $hash) {
			$out('  groupe '.$hash.' · '.$cOperationOpening->find(fn($e) => $e['hash'] === $hash)->count().' ligne(s)');
		}

		// Un justificatif suit le groupe par son hash, comme dans duplicate() : retirer l'ouverture le
		// détacherait sans le dire, et c'est à la structure de le détacher d'abord.
		if($hashes !== []) {

			$cProofOperation = \proof\Operation::model()
				->select(['hash', 'proof'])
				->whereHash('IN', $hashes)
				->getCollection();

			if($cProofOperation->notEmpty()) {
				throw new \Exception('L\'ouverture de '.$year.' porte '.$cProofOperation->count().' justificatif(s) rattaché(s) : rien n\'est retiré.');
			}

		}

		$cDocument = \financialYear\Document::model()
			->select(['type', 'generation'])
			->whereFinancialYear($eFinancialYear)
			->whereType('IN', [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED])
			->getCollection();

		$out('  documents d\'ouverture : '.$cDocument->count());

		if($write === FALSE) {
			$out('DRY-RUN : relancer avec write=1 pour retirer l\'ouverture.');
			return;
		}

		$contentIds = \financialYear\DocumentLib::getContentIds($eFinancialYear);

		\journal\Operation::model()->beginTransaction();

			foreach($hashes as $hash) {

				// L'affectation du résultat a sa suppression dans le produit, qui défait aussi ce qui
				// désigne son groupe ; les à-nouveaux n'en ont pas, et aucun rapprochement ni aucune
				// fiche ne peut les désigner sur un exercice qui ne porte rien d'autre. Un justificatif
				// le pourrait, et il a été refusé plus haut.
				if(\journal\OperationLib::isResultAllocationHash($hash)) {
					\journal\OperationLib::deleteResultAllocation($hash);
				} else {
					\journal\Operation::model()
						->whereFinancialYear($eFinancialYear)
						->whereHash($hash)
						->delete();
				}

			}

			// Un document d'ouverture vit et meurt avec l'ouverture qu'il imprime, et ses contenus PDF
			// sont nettoyés après la transaction par clean().
			\financialYear\Document::model()
				->whereFinancialYear($eFinancialYear)
				->whereType('IN', [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED])
				->delete();

			// openDate dit que l'ouverture de OTF a eu lieu, et conditionne l'archivage de ses
			// documents (acceptOpeningArchive()) : un exercice repris depuis un FEC n'en porte pas.
			// Ce n'est pas une propriété qu'on modifie : le produit la pose lui-même en direct à
			// l'ouverture (FinancialYearLib, ImportLib), et FinancialYearLib::update() journaliserait
			// une modification d'exercice que personne n'a faite.
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['openDate' => NULL]);

			\financialYear\FinancialYearLib::recalculateHasOpeningBalance(\financialYear\FinancialYearLib::getById($eFinancialYear['id']));

		\journal\Operation::model()->commit();

		\financialYear\DocumentLib::clean($contentIds);
		\financialYear\FinancialYearLib::deleteCache($eStructure);

		$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		$out('Ouverture retirée : '.\journal\Operation::model()->whereFinancialYear($eFinancialYear)->count().' écriture(s) restante(s), bilan d\'ouverture '.($eFinancialYear['hasOpeningBalance'] ? 'encore posé' : 'absent').', openDate '.($eFinancialYear['openDate'] ?? 'vide').'.');

		return;

	}

	/**
	 * Une structure qui attend sa reprise essaie souvent l'écran d'import elle-même, et laisse un
	 * import arrêté sur un avertissement ou une correspondance à trancher (chez une structure, #6 en
	 * feedback-requested). Il ne gêne pas la reprise, qui ne le consulte pas, mais la
	 * structure pourrait le terminer après la reprise et écrire le même FEC une seconde fois.
	 * On le retire par le geste « Annuler » de l'écran (financialYear/fec.p.php, doCancel).
	 */
	public static function cancel(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {


		self::getUser($eStructure, $arguments, $write, $out);

		$year = (string)($arguments['year'] ?? '');

		if($year === '') {
			throw new \Exception('Paramètre requis : year=<AAAA>');
		}

		$eFinancialYear = self::getByClosingYear($year, $arguments['endDate'] ?? NULL);

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ne couvre '.$year);
		}

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate']);
		$out(str_repeat('=', 78));

		$cImport = \financialYear\ImportLib::getByFinancialYear($eFinancialYear)
			->find(fn($eImport) => $eImport->acceptCancel());

		if($cImport->empty()) {
			$out('  aucun import en attente');
			return;
		}

		foreach($cImport as $eImport) {

			$out('  import #'.$eImport['id'].' '.$eImport['filename'].' du '.$eImport['createdAt'].' · '.$eImport['status'].($write ? ' → annulé' : ' à annuler'));

			if($write === FALSE) {
				continue;
			}

			$fw = new \FailWatch();

			$eImport->build(['status'], ['status' => \financialYear\Import::CANCELLED]);

			$fw->validate();

			\financialYear\ImportLib::update($eImport, ['status']);

			$fw->validate();

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_CANCEL, $eImport);

		}

		return;

	}

	/**
	 * Une structure clôt parfois vide l'exercice que le cabinet a tenu, pour ouvrir le suivant dans
	 * OTF (chez une structure, 2025 clos le 15/08/2026 sans une écriture). La tenue ne se change plus sur un
	 * exercice clos (getPropertiesUpdate()), et le FEC impose l'engagement dès qu'il porte des
	 * rattachements : on rouvre donc par le geste « Rouvrir » de l'écran (financialYear/index.p.php,
	 * doReopen), sous ses conditions (acceptReOpen()), et l'import en status=closed le refermera.
	 * Un exercice clos qui porte des écritures n'est pas de ce cas : il a été tenu dans OTF, et
	 * la reprise ne s'y substitue pas.
	 */
	public static function reopen(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {


		self::getUser($eStructure, $arguments, $write, $out);

		$year = (string)($arguments['year'] ?? '');

		if($year === '') {
			throw new \Exception('Paramètre requis : year=<AAAA>');
		}

		$eFinancialYear = self::getByClosingYear($year, $arguments['endDate'] ?? NULL);

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ne couvre '.$year);
		}

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'].' · '.$eFinancialYear['status']);
		$out(str_repeat('=', 78));

		if($eFinancialYear->isClosed() === FALSE) {
			$out('  déjà ouvert');
			return;
		}

		$operations = \journal\OperationLib::countByFinancialYear($eFinancialYear);

		if($operations > 0) {
			throw new \Exception('L\'exercice '.$year.' porte '.$operations.' écriture(s) : il a été tenu dans OTF, il ne se rouvre pas pour une reprise.');
		}

		if($eFinancialYear->acceptReOpen() === FALSE) {
			throw new \Exception('L\'écran refuserait de rouvrir l\'exercice '.$year.' (acceptReOpen()).');
		}

		if($write === FALSE) {
			$out('  clos le '.$eFinancialYear['closeDate'].' sans écriture, à rouvrir');
			return;
		}

		\financialYear\FinancialYearLib::reopen($eFinancialYear);

		$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		$out('  rouvert · '.$eFinancialYear['status']);

		return;

	}

	/**
	 * Un FEC sans CompAuxNum ne fait créer aucun tiers (ImportLib::extractThirdParties()), alors que
	 * beaucoup de cabinets (ISTEA, Cerfrance) remplissent CompAuxLib sur chaque ligne, en étiquette
	 * libre : un fournisseur ou un client le plus souvent, mais aussi « A NOUVEAU », « TVA »,
	 * « DOTATIONS AMORTS », « BANQUE ». Le tri demande un jugement, il se lit donc dans un fichier :
	 *
	 *   {
	 *     "exclure":   ["<libellé qui n'est pas un tiers>"],
	 *     "alias":     {"<libellé>": "<nom du tiers>"},
	 *     "tiers":     ["<libellé gardé tel quel comme nom>"],
	 *     "distincts": {"<nom>": ["<tiers de la structure à garder séparé>"]}
	 *   }
	 *
	 * Avec comptes=1, un FEC qui donne à chaque tiers son sous-compte de 401 ou de 411 (Isacompta) se
	 * classe de même, par le libellé de ce compte, et toute l'écriture prend le tiers qu'elle nomme seul.
	 *
	 * Les tiers sont créés par leur nom, sans numéro de compte. Sont rattachées les lignes de chaque
	 * import terminé, retrouvées dans le FEC que l'import conserve, les extournes que l'ouverture
	 * de l'exercice suivant en a tirées et les à-nouveaux de 401, de 404 et de 411 qu'elle a reportés
	 * ligne à ligne et qui sont restés sans tiers. Les à-nouveaux cumulés restent sans tiers : une
	 * ligne par compte n'en porte pas un seul. Une écriture qui porte déjà un tiers le garde, l'étape
	 * se relance donc sans effet.
	 */
	public static function tiers(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {



		$cFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->sort(['startDate' => SORT_ASC])
			->getCollection(index: 'id');

		$path = $arguments['tiers'] ?? NULL;

		if($path !== NULL and is_readable($path) === FALSE) {
			throw new \Exception('Classement des tiers illisible : '.$path);
		}

		$rules = ($path === NULL)
			? ['exclure' => [], 'alias' => [], 'tiers' => []]
			: json_decode(file_get_contents($path), TRUE, flags: JSON_THROW_ON_ERROR);

		$exclude = array_fill_keys($rules['exclure'], TRUE);
		$aliases = $rules['alias'];
		$names = array_fill_keys($rules['tiers'], TRUE);
		$distinct = $rules['distincts'] ?? [];

		$overlap = array_intersect_key($exclude, $aliases) + array_intersect_key($exclude, $names) + array_intersect_key($aliases, $names);

		if($overlap !== []) {
			throw new \Exception('Le classement range deux fois : '.implode(', ', array_keys($overlap)));
		}

		$cImport = \financialYear\Import::model()
			->select(['id', 'content', 'financialYear'])
			->whereStatus(\financialYear\Import::DONE)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$key = fn(string ...$parts) => implode('|', $parts);
		$amountKey = fn(float $amount) => number_format($amount, 2, '.', '');
		$opposite = fn(string $type) => $type === \journal\Operation::DEBIT ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;

		// Par exercice : [clé de la ligne => [nom du tiers ou NULL, …]] dans l'ordre du fichier, et de
		// même pour les extournes qu'elle a pu produire, dont la date et la pièce ne sont plus les siennes.
		$fecByYear = [];
		$fecReversedByYear = [];

		// [libellé non classé => [lignes, comptes touchés, un libellé d'écriture]]
		$unclassified = [];

		$byAccount = (($arguments['comptes'] ?? NULL) === '1');
		$prefixes = array_values(\thirdParty\ThirdParty::ACCOUNT_NUMBER_PREFIXES);

		foreach($cImport as $eImport) {

			$eFinancialYear = $cFinancialYear[$eImport['financialYear']['id']];

			$lines = \financialYear\ImportLib::getContentLines($eImport['content']);
			$delimiter = \financialYear\ImportLib::extractDelimiter($eImport['content']);
			$headerCols = explode($delimiter, array_shift($lines));
			$headerModel = \financialYear\ImportLib::extractModel($headerCols);

			$rows = [];

			// [journal|numéro d'écriture => [nom du tiers => TRUE]], pour comptes=1
			$namesByEntry = [];

			foreach($lines as $line) {

				[$journalCode, , $entryNumber, $date, $accountLabel, $accountName, $auxiliaryNumber, $label, $document, , $description, $debit, $credit] = \financialYear\ImportLib::extractLineElements($delimiter, $line, $headerCols, $headerModel);

				// Mêmes lectures que treatImport(), pour retomber sur ce qu'il a écrit.
				$date = \preaccounting\FecLib::toDate($date);

				if(\financialYear\FinancialYearLib::isDateInFinancialYear($date, $eFinancialYear) === FALSE) {
					continue;
				}

				$amount = round((float)str_replace(',', '.', $debit) - (float)str_replace(',', '.', $credit), 2);
				$type = $amount >= 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;

				$label = trim($label);

				// Isacompta n'écrit ni CompAuxNum ni CompAuxLib : chaque tiers a son sous-compte de 401 ou
				// de 411, et son nom est le libellé de ce compte. Le collectif seul (401, 41100000) n'en
				// nomme aucun.
				$prefix = array_find($prefixes, fn($prefix) => str_starts_with($accountLabel, $prefix));

				if(
					$byAccount and
					$label === '' and
					$prefix !== NULL and
					trim(mb_substr($accountLabel, mb_strlen($prefix)), '0') !== ''
				) {
					$label = trim($accountName);
				}

				// Un CompAuxNum fait créer son tiers à l'import, avec son numéro de compte, mais seulement à
				// l'engagement (ImportLib::extractThirdParties()) : en trésorerie, son libellé se classe ici.
				$hasAuxiliaryThirdParty = (trim($auxiliaryNumber) !== '' and $eFinancialYear['accountingType'] === \financialYear\FinancialYear::ACCRUAL);

				if($label === '' or $hasAuxiliaryThirdParty or isset($exclude[$label])) {
					$name = NULL;
				} else if(isset($aliases[$label])) {
					$name = $aliases[$label];
				} else if(isset($names[$label])) {
					$name = $label;
				} else {
					$unclassified[$label]['lines'] = ($unclassified[$label]['lines'] ?? 0) + 1;
					$unclassified[$label]['accounts'][mb_substr($accountLabel, 0, 3)] = TRUE;
					$unclassified[$label]['example'] ??= mb_substr(trim($description), 0, 30);
					$name = NULL;
				}

				$entry = $key(trim($journalCode), trim($entryNumber));

				if($name !== NULL) {
					$namesByEntry[$entry][$name] = TRUE;
				}

				$rows[] = [$entry, $hasAuxiliaryThirdParty, $name, $date, $accountLabel, trim($document), trim($description), $type, $amountKey(abs($amount))];

			}

			foreach($rows as [$entry, $hasAuxiliaryThirdParty, $name, $date, $accountLabel, $document, $description, $type, $amount]) {

				// Seule la ligne du sous-compte nomme le tiers : les autres lignes de son écriture le
				// reçoivent aussi, comme chez un cabinet qui écrit CompAuxLib sur chaque ligne. Une écriture
				// qui nomme plusieurs tiers (à-nouveaux, OD de lettrage) ne le donne qu'à leurs lignes.
				if(
					$byAccount and
					$name === NULL and
					$hasAuxiliaryThirdParty === FALSE and
					count($namesByEntry[$entry] ?? []) === 1
				) {
					$name = array_key_first($namesByEntry[$entry]);
				}

				$fecByYear[$eFinancialYear['id']][$key($date, $accountLabel, $document, $description, $type, $amount)][] = $name;
				$fecReversedByYear[$eFinancialYear['id']][$key($accountLabel, $description, $opposite($type), $amount)][] = $name;

			}

		}

		if($unclassified !== []) {

			ksort($unclassified);

			$out(count($unclassified).' libellé(s) à classer (libellé, lignes, comptes, exemple) :');

			foreach($unclassified as $label => $detail) {
				$out('  '.implode("\t", [$label, $detail['lines'], implode(',', array_keys($detail['accounts'])), $detail['example']]));
			}

			if($path === NULL) {
				return;
			}

			throw new \Exception(count($unclassified).' libellé(s) absent(s) de '.$path.', rien n\'est écrit.');

		}

		$select = ['id', 'date', 'accountLabel', 'document', 'documentDate', 'description', 'type', 'amount', 'thirdParty', 'letteredAt'];

		// Ce que l'ouverture recopie d'une ligne ouverte sur son à-nouveau (OpeningLib::applyThirdPartyDetail())
		$openingKey = fn(\journal\Operation $eOperation) => $key($eOperation['accountLabel'], trim($eOperation['document'] ?? ''), $eOperation['documentDate'] ?? $eOperation['date'], trim($eOperation['description']), $eOperation['type'], $amountKey($eOperation['amount']));

		// [id de l'écriture => nom du tiers ou NULL]
		$assignments = [];
		$cOperationAll = new \Collection();

		foreach($fecByYear as $financialYearId => $fecByKey) {

			$eFinancialYear = $cFinancialYear[$financialYearId];

			$cOperation = \journal\Operation::model()
				->select($select)
				->whereFinancialYear($eFinancialYear)
				->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
				->sort(['id' => SORT_ASC])
				->getCollection();

			$unmatched = [];

			foreach($cOperation as $eOperation) {

				$operationKey = $key($eOperation['date'], $eOperation['accountLabel'], trim($eOperation['document'] ?? ''), trim($eOperation['description']), $eOperation['type'], $amountKey($eOperation['amount']));

				if(($fecByKey[$operationKey] ?? []) === []) {
					$unmatched[] = '#'.$eOperation['id'].' '.$operationKey;
					continue;
				}

				$assignments[$eOperation['id']] = array_shift($fecByKey[$operationKey]);

			}

			if($unmatched !== []) {
				throw new \Exception(count($unmatched).' écriture(s) de l\'exercice '.$eFinancialYear->getLabel().' sans ligne au FEC, rien n\'est écrit : '.implode(' · ', array_slice($unmatched, 0, 5)));
			}

			$cOperationAll->mergeCollection($cOperation);

			$nextStartDate = date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day'));
			$eFinancialYearNext = $cFinancialYear->find(fn($e) => $e['startDate'] === $nextStartDate, limit: 1, default: new \financialYear\FinancialYear());

			$reversed = 0;
			$opened = 0;

			if($eFinancialYearNext->notEmpty()) {

				// OpeningLib::getReversableData() reprend le libellé de la ligne extournée, suivi de celui de l'ouverture.
				$suffix = ' - '.new \financialYear\FinancialYearUi()->getOpeningDescription($eFinancialYear);
				$fecReversedByKey = $fecReversedByYear[$financialYearId];

				$cOperationReversed = \journal\Operation::model()
					->select($select)
					->whereFinancialYear($eFinancialYearNext)
					->whereDate($eFinancialYearNext['startDate'])
					->whereIsOpening(FALSE)
					->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_RETAINED)
					->whereDescription('LIKE', '%'.$suffix)
					->sort(['id' => SORT_ASC])
					->getCollection();

				foreach($cOperationReversed as $eOperation) {

					$description = mb_substr($eOperation['description'], 0, mb_strlen($eOperation['description']) - mb_strlen($suffix));
					$operationKey = $key($eOperation['accountLabel'], trim($description), $eOperation['type'], $amountKey($eOperation['amount']));

					if(($fecReversedByKey[$operationKey] ?? []) === []) {
						throw new \Exception('Extourne #'.$eOperation['id'].' de l\'exercice '.$eFinancialYearNext->getLabel().' sans ligne d\'origine au FEC, rien n\'est écrit : '.$operationKey);
					}

					$assignments[$eOperation['id']] = array_shift($fecReversedByKey[$operationKey]);
					$reversed++;

				}

				$cOperationAll->mergeCollection($cOperationReversed);

				// Quand l'ouverture reporte chaque ligne ouverte d'un compte de tiers en un à-nouveau qui la recopie,
				// tiers compris (OpeningLib::getRetainedEarningsToWrite()), le règlement retrouve cet à-nouveau par
				// son compte, son tiers et sa pièce (LetteringLib::getOpeningKey()). L'ouverture passe avant cette
				// étape : l'à-nouveau d'une ligne du FEC a été écrit sans tiers et reçoit ici celui de sa ligne, sans
				// quoi il ne lui répond plus. Deux lignes du FEC que rien de ce qui est recopié ne distingue se
				// valent, l'ordre dans lequel leurs tiers sont rendus est donc indifférent.
				// Un à-nouveau groupé, une ligne par compte, ne recopie aucune ligne et ne répond à aucune clé.

				// [clé de la ligne ouverte => [nom du tiers ou NULL, …]]
				$namesByOpeningKey = [];

				foreach($cOperation as $eOperation) {

					// Une ligne lettrée est soldée : l'ouverture ne la reporte pas (OperationLib::getThirdPartyForOpening()).
					if($eOperation['letteredAt'] === NULL) {
						$namesByOpeningKey[$openingKey($eOperation)][] = $assignments[$eOperation['id']];
					}

				}

				$cOperationOpening = \journal\Operation::model()
					->select($select)
					->whereFinancialYear($eFinancialYearNext)
					->whereDate($eFinancialYearNext['startDate'])
					->whereIsOpening(TRUE)
					->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_RETAINED)
					->where(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
					->sort(['id' => SORT_ASC])
					->getCollection();

				foreach($cOperationOpening as $eOperation) {

					// L'à-nouveau qui porte un tiers l'a reçu de sa ligne à l'ouverture ou d'un passage précédent de
					// l'étape : il n'attend rien, et prendrait sinon le nom destiné à l'à-nouveau d'une ligne jumelle du FEC.
					if($eOperation['thirdParty']->notEmpty()) {
						continue;
					}

					$operationKey = $openingKey($eOperation);

					// Aucune ligne du FEC ne lui répond.
					if(($namesByOpeningKey[$operationKey] ?? []) === []) {
						continue;
					}

					$name = array_shift($namesByOpeningKey[$operationKey]);
					$assignments[$eOperation['id']] = $name;

					if($name !== NULL) {
						$opened++;
					}

				}

				$cOperationAll->mergeCollection($cOperationOpening);

			}

			$out('Exercice '.$eFinancialYear->getLabel().' : '.$cOperation->count().' écriture(s) appariée(s)'.($reversed > 0 ? ', '.$reversed.' extourne(s) en '.$eFinancialYearNext->getLabel() : '').($opened > 0 ? ', '.$opened.' à-nouveau(x) de tiers en '.$eFinancialYearNext->getLabel().($eFinancialYearNext->isClosed() ? ', exercice clos' : ', exercice ouvert') : ''));

		}

		// Un tiers saisi à la main ne porte pas le libellé du cabinet (« Crédit Agricole Centre »
		// contre « CREDIT AGRICOLE ») : la recherche par nom exact de getOrCreateByName() le doublerait.
		// Chaque nom est donc comparé, mot à mot après normalizeName(), aux tiers présents avant
		// l'étape. Mêmes mots : le tiers existant est repris. Les mots de l'un contenus dans l'autre :
		// l'étape s'arrête tant que le classement n'a pas tranché, par un alias vers le tiers existant
		// ou une entrée "distincts" qui les garde séparés.
		$counts = array_count_values(array_filter($assignments, fn($name) => $name !== NULL));
		ksort($counts);

		$cThirdPartyExisting = \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->sort(['name' => SORT_ASC])
			->getCollection();

		$words = function(string $name): array {
			$list = array_unique(\thirdParty\ThirdPartyLib::normalizeName($name));
			sort($list);
			return $list;
		};

		$existingWords = [];
		$existingKeys = [];

		foreach($cThirdPartyExisting as $eThirdPartyExisting) {
			$existingWords[$eThirdPartyExisting['id']] = $words($eThirdPartyExisting['name']);
			$existingKeys[$eThirdPartyExisting['id']] = \thirdParty\ThirdPartyLib::getNameKey($eThirdPartyExisting['name']);
		}

		// [nom => tiers existant retrouvé par son nom ou ses mots]
		$resolved = [];
		$conflicts = [];

		foreach($counts as $name => $count) {

			$nameWords = $words($name);
			$nameLetters = \thirdParty\ThirdPartyLib::getNameKey($name);

			foreach($cThirdPartyExisting as $eThirdPartyExisting) {

				// Même nom à la casse près, ou même clé ThirdPartyLib::getNameKey() (mêmes mots, ou mêmes lettres une
				// fois les mots collés, un chiffre valant une espace) : le tiers existant est repris d'office.
				// L'étape Tiers de l'import part de la même clé, y ajoute les nombres du nom
				// (ImportLib::getThirdPartyNameKey()) et ne rattache d'avance que le même nom : elle se juge à
				// l'écran, la reprise par son classement.
				if(
					mb_strtolower($eThirdPartyExisting['name']) === mb_strtolower($name) or
					($nameLetters !== '' and $existingKeys[$eThirdPartyExisting['id']] === $nameLetters)
				) {
					$resolved[$name] = $eThirdPartyExisting;
					continue 2;
				}

			}

			if($nameWords === []) {
				continue;
			}

			foreach($cThirdPartyExisting as $eThirdPartyExisting) {

				$candidateWords = $existingWords[$eThirdPartyExisting['id']];

				if($candidateWords === []) {
					continue;
				}

				// Un nom contenu dans l'autre (« BIOCOOP » et « BIOCOOP Checy ») : un mot seul en commun
				// (« SARL », « Val de Loire ») ne dit rien. Les lettres collées aussi, un cabinet écrivant
				// souvent sans espace (« BIOCOOPCHECY ») ; en deçà de cinq lettres, une inclusion ne dit
				// rien (« msa » dans « gsmsandillon »).
				$candidateLetters = implode('', $candidateWords);

				$contained = (
					array_diff($nameWords, $candidateWords) === [] or
					array_diff($candidateWords, $nameWords) === [] or
					(mb_strlen($candidateLetters) >= 5 and str_contains($nameLetters, $candidateLetters)) or
					(mb_strlen($nameLetters) >= 5 and str_contains($candidateLetters, $nameLetters))
				);

				if($contained and in_array($eThirdPartyExisting['name'], $distinct[$name] ?? [], TRUE) === FALSE) {
					$conflicts[] = $name.' ≈ '.$eThirdPartyExisting['name'].' (#'.$eThirdPartyExisting['id'].')';
				}

			}

		}

		if($conflicts !== []) {
			throw new \Exception(count($conflicts).' nom(s) proche(s) d\'un tiers de la structure, à trancher dans '.$path.' ("alias" ou "distincts"), rien n\'est écrit :'."\n  ".implode("\n  ", $conflicts));
		}

		if($write) {
			\journal\Operation::model()->beginTransaction();
		}

		$cThirdParty = [];
		$created = 0;

		foreach($counts as $name => $count) {

			if(isset($resolved[$name])) {
				$cThirdParty[$name] = $resolved[$name];
				$status = 'existant « '.$resolved[$name]['name'].' » #'.$resolved[$name]['id'];
			} else {
				$cThirdParty[$name] = $write ? \thirdParty\ThirdPartyLib::getOrCreateByName($name) : new \thirdParty\ThirdParty();
				$created++;
				$status = $write ? 'créé #'.$cThirdParty[$name]['id'] : 'à créer';
			}

			$out('  '.str_pad($name, 36).' '.str_pad((string)$count, 5, ' ', STR_PAD_LEFT).' écriture(s)  '.$status);

		}

		$updated = 0;
		$kept = 0;

		foreach($cOperationAll as $eOperation) {

			$name = $assignments[$eOperation['id']] ?? NULL;

			if($name === NULL) {
				continue;
			}

			if($eOperation['thirdParty']->notEmpty()) {
				$kept++;
				continue;
			}

			$updated++;

			if($write === FALSE) {
				continue;
			}

			// Écriture née d'un import FEC ou de l'ouverture : acceptWrite() la ferme à l'écran, pour ses
			// montants, ses comptes et sa date. Le tiers n'en change aucun, et c'est ce que l'import aurait
			// posé si le cabinet avait exporté un CompAuxNum. build() n'aurait vérifié que l'existence du
			// tiers, qui vient d'être lu ou créé ci-dessus.
			$eOperation['thirdParty'] = $cThirdParty[$name];
			\journal\OperationLib::update($eOperation, ['thirdParty']);

		}

		$out('Tiers : '.count($counts).' dont '.$created.($write ? ' créé(s)' : ' à créer').' · écritures '.($write ? 'rattachées' : 'à rattacher').' : '.$updated.' · déjà rattachées, laissées : '.$kept);

		if($write === FALSE) {
			$out('DRY-RUN : relancer avec write=1 pour écrire.');
			return;
		}

		\thirdParty\ThirdPartyLib::rebuildRoles();

		\journal\Operation::model()->commit();

		$out('Tiers écrits.');

		return;

	}

	/**
	 * Avant la garde anti-doublon d'ImportLib::create() (ce4f67c38, 31/08/2026), rien n'empêchait
	 * de déposer deux fois le même fichier sur le même exercice : une structure l'a fait le 04/08/2026,
	 * sept minutes d'écart, et porte chacune des 250 écritures en double.
	 *
	 * Les écritures d'un import fait avant do322 ne désignent pas l'import qui les a écrites, et c'est
	 * le cas des doublons de cette structure ; depuis, journal\Operation.import le dit. treatImport() les insère toutes
	 * dans une transaction et pose createdAt = NOW(), puis marque l'import terminé dans le même
	 * geste : elles naissent donc entre la création de l'import et sa dernière mise à jour. Pour
	 * que la fenêtre ne puisse pas se tromper d'import, on exige que les écritures de l'import
	 * retiré soient, ligne pour ligne, celles de l'import gardé.
	 */
	public static function duplicate(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		$eImport = self::getImportDone($arguments);

		$eFinancialYear = $eImport['financialYear'];

		// Le contenu se compare une fois chargé des deux côtés : la lecture perd le saut de ligne final
		// que la base conserve, donc un whereContent() sur la valeur lue ne trouve pas même sa ligne.
		$eImportKept = \financialYear\Import::model()
			->select(['id', 'filename', 'content', 'createdAt', 'updatedAt'])
			->whereFinancialYear($eFinancialYear)
			->whereStatus(\financialYear\Import::DONE)
			->whereId('<', $eImport['id'])
			->sort(['id' => SORT_ASC])
			->getCollection()
			->find(fn($e) => $e['content'] === $eImport['content'], limit: 1, default: new \financialYear\Import());

		if($eImportKept->empty()) {
			throw new \Exception('Aucun import terminé plus ancien ne porte le même fichier sur l\'exercice #'.$eFinancialYear['id'].' : l\'import #'.$eImport['id'].' n\'est pas un doublon.');
		}

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'].' · '.$eFinancialYear['status']);
		$out('  import gardé   #'.$eImportKept['id'].' '.$eImportKept['filename'].' du '.$eImportKept['createdAt']);
		$out('  import retiré  #'.$eImport['id'].' '.$eImport['filename'].' du '.$eImport['createdAt']);
		$out(str_repeat('=', 78));

		$cOperationKept = self::getImportOperations($eImport, $eImportKept);
		$cOperation = self::getImportOperations($eImport, $eImport);

		$key = fn(\journal\Operation $e) => implode('|', [
			$e['date'], $e['journalCode']['id'] ?? '', $e['accountNumber'], $e['accountLabel'],
			$e['description'], $e['document'] ?? '', $e['type'], $e['amount'], (int)$e['isOpening'],
		]);

		$keysKept = $cOperationKept->makeArray($key);
		$keys = $cOperation->makeArray($key);
		sort($keysKept);
		sort($keys);

		$lines = count(\financialYear\ImportLib::getContentLines($eImport['content'])) - 1;

		$out('  lignes du fichier     '.$lines);
		$out('  écritures de #'.$eImportKept['id'].'      '.$cOperationKept->count());
		$out('  écritures de #'.$eImport['id'].'      '.$cOperation->count());

		if($cOperation->empty() or $keys !== $keysKept) {
			throw new \Exception('Les écritures de l\'import #'.$eImport['id'].' ne sont pas, ligne pour ligne, celles de l\'import #'.$eImportKept['id'].' : rien n\'est retiré.');
		}

		self::removeImport($eImport, $cOperation, $write, $out);

	}

	/**
	 * Avant que treatImport() refuse un import terminé (da47545a5, 26/09/2026), un import remis en
	 * file après son traitement était réécrit en entier : une structure porte ainsi deux fois les 858 lignes
	 * de son exercice 2025, écrites par le même import à 15:46 puis à 15:51 le 20/05/2026. Il n'y a
	 * qu'un import, donc duplicate() ne s'applique pas, et il reste terminé : seules les écritures des
	 * passages suivants partent.
	 *
	 * Un passage écrit toutes ses lignes dans une transaction, sous des hash qu'il tire lui-même : les
	 * écritures de l'import, prises dans l'ordre de leurs id, se découpent donc en passages de la taille
	 * du fichier. Chaque passage doit être, ligne pour ligne, le fichier de l'import, et ses groupes ne
	 * doivent appartenir qu'à lui ; sinon rien n'est retiré.
	 */
	public static function replay(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		$eImport = self::getImportDone($arguments);

		$eFinancialYear = $eImport['financialYear'];

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'].' · '.$eFinancialYear['status']);
		$out('  import #'.$eImport['id'].' du '.$eImport['createdAt'].', terminé le '.$eImport['updatedAt']);
		$out(str_repeat('=', 78));

		// Les écritures se rattachent à l'import par leur date de création : un autre import terminé
		// du même exercice dont le traitement croise cette fenêtre y mêlerait les siennes.
		$nImportCrossing = \financialYear\Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereStatus(\financialYear\Import::DONE)
			->whereId('!=', $eImport['id'])
			->whereCreatedAt('<=', $eImport['updatedAt'])
			->whereUpdatedAt('>=', $eImport['createdAt'])
			->count();

		if($nImportCrossing > 0) {
			throw new \Exception($nImportCrossing.' autre(s) import(s) terminé(s) de l\'exercice #'.$eFinancialYear['id'].' croisent l\'import #'.$eImport['id'].' : ses passages ne se séparent pas des leurs.');
		}

		$cOperation = \journal\Operation::model()
			->select(['id', 'hash', 'date', 'accountLabel', 'type', 'amount', 'lettering'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
			->whereCreatedAt('>=', $eImport['createdAt'])
			->whereCreatedAt('<=', $eImport['updatedAt'])
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		$keysFile = self::getFecKeys($eImport, $eFinancialYear);
		sort($keysFile);

		$lines = count($keysFile);

		$out('  lignes du fichier     '.$lines);
		$out('  écritures de l\'import '.$cOperation->count());

		if($lines === 0 or $cOperation->count() % $lines !== 0) {
			throw new \Exception('Les écritures de l\'import #'.$eImport['id'].' ne font pas un nombre entier de passages de '.$lines.' lignes : rien n\'est retiré.');
		}

		$runs = intdiv($cOperation->count(), $lines);

		$out('  passages              '.$runs);

		if($runs === 1) {
			$out('L\'import #'.$eImport['id'].' n\'a été écrit qu\'une fois : rien à retirer.');
			return;
		}

		$passages = array_fill(0, $runs, ['keys' => [], 'hashes' => []]);
		$cOperationRemoved = new \Collection();
		$position = 0;

		foreach($cOperation as $eOperation) {

			$run = intdiv($position++, $lines);

			$passages[$run]['keys'][] = implode('|', [
				$eOperation['date'], $eOperation['accountLabel'], number_format($eOperation['type'] === \journal\Operation::DEBIT ? $eOperation['amount'] : -$eOperation['amount'], 2, '.', ''),
			]);
			$passages[$run]['hashes'][$eOperation['hash']] = TRUE;

			if($run > 0) {
				$cOperationRemoved[$eOperation['id']] = $eOperation;
			}

		}

		$hashesSeen = [];

		foreach($passages as $run => $passage) {

			sort($passage['keys']);

			if($passage['keys'] !== $keysFile) {
				throw new \Exception('Le passage '.($run + 1).' de l\'import #'.$eImport['id'].' n\'est pas, ligne pour ligne, son fichier : rien n\'est retiré.');
			}

			if(array_intersect_key($passage['hashes'], $hashesSeen) !== []) {
				throw new \Exception('Le passage '.($run + 1).' de l\'import #'.$eImport['id'].' partage un groupe avec un passage précédent : rien n\'est retiré.');
			}

			$hashesSeen += $passage['hashes'];

		}

		// Un exercice clos par l'import lui-même (statut demandé au dépôt) n'a rien arrêté que ces
		// lignes. Des à-nouveaux écrits depuis sur l'exercice suivant ont été calculés sur le double :
		// les retirer seul les laisserait faux, la question revient alors à la structure.
		if($eFinancialYear->acceptAdd() === FALSE) {

			if($eImport['financialYearStatus'] !== \financialYear\Import::CLOSED) {
				throw new \Exception('L\'exercice #'.$eFinancialYear['id'].' a été clos après l\'import : retirer ses écritures changerait des comptes arrêtés, la question revient à la structure.');
			}

			$cFinancialYearNext = FinancialYear::model()
				->select(['id'])
				->whereStartDate('>', $eFinancialYear['endDate'])
				->getCollection();

			$nOpening = $cFinancialYearNext->empty() ? 0 : \journal\Operation::model()
				->whereFinancialYear('IN', $cFinancialYearNext)
				->whereIsOpening(TRUE)
				->count();

			if($nOpening > 0) {
				throw new \Exception($nOpening.' écriture(s) d\'à-nouveau sur les exercices suivants ont été calculées sur le double : rien n\'est retiré, la question revient à la structure.');
			}

			$out('  exercice clos par l\'import, aucun à-nouveau écrit depuis sur les exercices suivants');

		}

		self::assertDetachable($eImport, $cOperationRemoved, $out);

		$out('  écritures à retirer   '.$cOperationRemoved->count().', passages 2 à '.$runs);

		if($write === FALSE) {
			$out('DRY-RUN : relancer avec write=1 pour retirer les écritures en double de l\'import #'.$eImport['id'].'.');
			return;
		}

		\journal\Operation::model()->beginTransaction();

			\journal\OperationLib::deleteImported($cOperationRemoved);

			\financialYear\FinancialYearLib::recalculateHasOpeningBalance(\financialYear\FinancialYearLib::getById($eFinancialYear['id']));

			DocumentLib::cleanBilanCache($eFinancialYear);

		\journal\Operation::model()->commit();

		\financialYear\FinancialYearLib::deleteCache($eStructure);

		$out($cOperationRemoved->count().' écritures en double retirées, l\'import #'.$eImport['id'].' reste terminé.');

	}

	/**
	 * Une structure importe parfois elle-même le FEC que la reprise doit remplacer. Cogilog numérote
	 * toutes ses écritures 0, et treatImport() fait alors de chaque journal une seule écriture
	 * (une structure, 12/10/2026 : six écritures pour 2 263 lignes), sans à-nouveau, dans un exercice dont la
	 * tenue ne se change plus dès qu'il porte une écriture.
	 *
	 * On ne retire que ce que la reprise réécrit : le fichier qui remplace l'import (fec=) doit porter
	 * les mêmes lignes. Chaque écart, ligne de l'import absente du fichier ou ligne du fichier absente
	 * de l'import, s'imprime, et leur nombre se recopie dans ecart= : rien n'est retiré tant qu'il ne
	 * tombe pas juste, la structure ayant pu corriger son fichier entre les deux. Les écritures sont
	 * aussi comparées au contenu de l'import, ligne pour ligne, pour que la fenêtre de dates de
	 * getImportOperations() ne prenne pas une écriture d'un autre import.
	 */
	public static function withdraw(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		$path = (string)($arguments['fec'] ?? '');

		if($path === '' or is_readable($path) === FALSE) {
			throw new \Exception('Paramètre requis : fec=<chemin du fichier qui remplace l\'import>');
		}

		$eImport = self::getImportDone($arguments);

		$eFinancialYear = $eImport['financialYear'];

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'].' · '.$eFinancialYear['status']);
		$out('  import retiré  #'.$eImport['id'].' '.$eImport['filename'].' du '.$eImport['createdAt']);
		$out('  remplacé par   '.basename($path));
		$out(str_repeat('=', 78));

		$cOperation = self::getImportOperations($eImport, $eImport);

		$keysOperation = $cOperation->makeArray(fn(\journal\Operation $e) => implode('|', [
			$e['date'], $e['accountLabel'], number_format($e['type'] === \journal\Operation::DEBIT ? $e['amount'] : -$e['amount'], 2, '.', ''),
		]));
		$keysImport = self::getFecKeys($eImport, $eFinancialYear);
		$keysFile = self::getFecKeys(new \financialYear\Import(['content' => file_get_contents($path), 'rules' => $eImport['rules']]), $eFinancialYear);

		sort($keysOperation);
		sort($keysImport);

		$out('  lignes de l\'import    '.count($keysImport));
		$out('  écritures             '.count($keysOperation));
		$out('  lignes du fichier     '.count($keysFile));

		if($cOperation->empty() or $keysOperation !== $keysImport) {
			throw new \Exception('Les écritures de l\'import #'.$eImport['id'].' ne sont pas, ligne pour ligne, celles de son fichier : rien n\'est retiré.');
		}

		$countImport = array_count_values($keysImport);
		$countFile = array_count_values($keysFile);

		$differences = [];

		foreach([['import seul ', $countImport, $countFile], ['fichier seul', $countFile, $countImport]] as [$side, $countFrom, $countTo]) {

			foreach($countFrom as $key => $count) {

				for($missing = $count - ($countTo[$key] ?? 0); $missing > 0; $missing--) {
					$differences[] = '  '.$side.'  '.str_replace('|', '  ', $key);
				}

			}

		}

		foreach($differences as $difference) {
			$out($difference);
		}

		$out('  écarts                '.count($differences));

		if((int)($arguments['ecart'] ?? -1) !== count($differences)) {

			if($write) {
				throw new \Exception('ecart='.count($differences).' est attendu, après lecture de chaque écart ci-dessus : rien n\'est retiré.');
			}

			$out('  ecart='.count($differences).' à poser avec write=1, après lecture de chaque écart ci-dessus');

		}

		self::removeImport($eImport, $cOperation, $write, $out);

	}

	private static function getImportDone(array $arguments): \financialYear\Import {

		$importId = (int)($arguments['import'] ?? 0);

		if($importId === 0) {
			throw new \Exception('Paramètre requis : import=<id de l\'import à retirer>');
		}

		$eImport = \financialYear\Import::model()
			->select(['id', 'status', 'financialYearStatus', 'filename', 'content', 'rules', 'createdAt', 'updatedAt', 'financialYear' => \financialYear\FinancialYear::getSelection()])
			->whereId($importId)
			->get();

		if($eImport->empty() or $eImport['status'] !== \financialYear\Import::DONE) {
			throw new \Exception('L\'import #'.$importId.' n\'existe pas ou n\'est pas terminé.');
		}

		return $eImport;

	}

	/**
	 * Les écritures nées pendant l'import $eImportWindow, sur l'exercice de $eImport.
	 */
	private static function getImportOperations(\financialYear\Import $eImport, \financialYear\Import $eImportWindow): \Collection {

		return \journal\Operation::model()
			->select(['id', 'hash', 'date', 'journalCode', 'accountNumber', 'accountLabel', 'description', 'document', 'type', 'amount', 'isOpening', 'lettering', 'thirdParty'])
			->whereFinancialYear($eImport['financialYear'])
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
			->whereCreatedAt('>=', $eImportWindow['createdAt'])
			->whereCreatedAt('<=', $eImportWindow['updatedAt'])
			->getCollection(index: 'id');

	}

	/**
	 * Une clé par ligne d'un FEC, date, compte et montant signé, telle que treatImport() l'écrirait :
	 * même lecture (extractLineElements()), mêmes lignes écartées hors de l'exercice, même compte de
	 * tiers. Le libellé n'en fait pas partie, son encodage changeant d'un export à l'autre.
	 */
	private static function getFecKeys(\financialYear\Import $eImport, FinancialYear $eFinancialYear): array {

		$lines = \financialYear\ImportLib::getContentLines($eImport['content']);
		$header = array_shift($lines);
		$delimiter = \financialYear\ImportLib::extractDelimiter($eImport['content']);
		$headerCols = explode($delimiter, $header);
		$headerModel = \financialYear\ImportLib::extractModel($headerCols);

		$keys = [];

		foreach($lines as $line) {

			$cols = \financialYear\ImportLib::extractLineElements($delimiter, $line, $headerCols, $headerModel);

			$date = \preaccounting\FecLib::toDate($cols[\preaccounting\FecLib::FEC_COLUMN_DATE]);

			if(FinancialYearLib::isDateInFinancialYear($date, $eFinancialYear) === FALSE) {
				continue;
			}

			[, , , , $compteNum, , $compAuxNum] = $cols;
			$debit = (float)str_replace(',', '.', $cols[\preaccounting\FecLib::FEC_COLUMN_DEBIT]);
			$credit = (float)str_replace(',', '.', $cols[\preaccounting\FecLib::FEC_COLUMN_CREDIT]);

			$keys[] = implode('|', [
				$date,
				\financialYear\ImportLib::getThirdPartyAccountNumber($eImport['rules']['tiers'] ?? [], $compteNum, $compAuxNum) ?? $compteNum,
				number_format(round($debit - $credit, 2), 2, '.', ''),
			]);

		}

		return $keys;

	}

	/**
	 * Ce qui s'est accroché aux écritures depuis l'import : les retirer le déferait, et rien ne dit
	 * que la structure ne s'est pas appuyée sur elles. Une déclaration de TVA arrêtée ne bloque pas,
	 * elle se signale.
	 */
	private static function assertDetachable(\financialYear\Import $eImport, \Collection $cOperation, \Closure $out): void {

		$eFinancialYear = $eImport['financialYear'];

		$blockers = [];

		$cOperationCashflow = \journal\OperationCashflow::model()
			->select(['operation', 'cashflow'])
			->whereOperation('IN', $cOperation)
			->getCollection();

		foreach($cOperationCashflow as $eOperationCashflow) {
			$blockers[] = 'écriture #'.$eOperationCashflow['operation']['id'].' rapprochée de l\'opération bancaire #'.$eOperationCashflow['cashflow']['id'];
		}

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation', 'asset'])
			->whereOperation('IN', $cOperation)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {
			$blockers[] = 'écriture #'.$eOperationAsset['operation']['id'].' rattachée à la fiche #'.$eOperationAsset['asset']['id'];
		}

		foreach(\journal\DeferralLib::getByOperations($cOperation) as $eDeferral) {
			$blockers[] = 'écriture #'.$eDeferral['operation']['id'].' portant une charge ou un produit constaté d\'avance';
		}

		// Un justificatif suit le groupe par son hash : retirer le groupe le détacherait sans le dire.
		$cProofOperation = \proof\Operation::model()
			->select(['proof', 'hash'])
			->whereHash('IN', array_unique($cOperation->getColumn('hash')))
			->getCollection();

		foreach($cProofOperation as $eProofOperation) {
			$blockers[] = 'groupe '.$eProofOperation['hash'].' portant le justificatif #'.$eProofOperation['proof']['id'];
		}

		// number et validatedAt ne disent rien ici : treatImport() pose les deux sur chaque ligne, le
		// numéro venant de l'EcritureNum du fichier ou de sa renumérotation.
		foreach($cOperation as $eOperation) {

			if($eOperation['lettering'] !== NULL) {
				$blockers[] = 'écriture #'.$eOperation['id'].' lettrée ('.$eOperation['lettering'].')';
			}

		}

		$cOperationLinked = \journal\Operation::model()
			->select(['id', 'operation'])
			->whereOperation('IN', $cOperation)
			->whereId('NOT IN', $cOperation)
			->getCollection();

		foreach($cOperationLinked as $eOperationLinked) {
			$blockers[] = 'écriture #'.$eOperationLinked['id'].', hors de l\'import, liée à l\'écriture #'.$eOperationLinked['operation']['id'];
		}

		if($blockers !== []) {
			foreach($blockers as $blocker) {
				$out('  ! '.$blocker);
			}
			throw new \Exception(count($blockers).' écriture(s) de l\'import #'.$eImport['id'].' portent un rattachement : rien n\'est retiré.');
		}

		// Une déclaration de TVA arrêtée a pu compter ces écritures : on ne la touche pas, elle a été
		// déposée telle quelle, mais la structure doit le savoir.
		$cDeclaration = \vat\Declaration::model()
			->select(['id', 'from', 'to', 'status'])
			->whereFinancialYear($eFinancialYear)
			->whereStatus('!=', \vat\Declaration::DRAFT)
			->getCollection();

		foreach($cDeclaration as $eDeclaration) {
			$out('  déclaration de TVA #'.$eDeclaration['id'].' du '.$eDeclaration['from'].' au '.$eDeclaration['to'].' · '.$eDeclaration['status'].' : à relire avec la structure');
		}

	}

	/**
	 * Supprime un exercice ouvert et tout ce qu'il porte, pour une structure qui recommence la comptabilité de cet
	 * exercice (décidé le 2026-12-09). Les écritures validées ne s'effacent que si toutes viennent d'un FEC importé, qui
	 * les a recopiées validées du logiciel d'origine : une copie importée n'est pas un enregistrement du livre-journal
	 * de OTF (règle retenue pour la réinitialisation, `company\ResetLib::fillRefusals()`), alors qu'une écriture que OTF a
	 * validée reste intangible (PCG, art. 1031-3).
	 *
	 * Rien ne s'efface tant qu'une raison tient : un exercice clos par OTF ou suivi d'un autre, un import en cours, une écriture
	 * validée par OTF, une trace de verrouillage, de clôture ou de FEC sorti de OTF sur l'exercice, une archive, une
	 * déclaration de TVA qui n'est plus un brouillon, une liasse déposée ou un envoi aux impôts. Puis dans cet ordre :
	 * - chaque import terminé se retire par ImportLib::withdraw(), qui garde ses propres refus sauf `numberedSince`, et
	 *   dont le journal, gardé dix ans, porte les pièces, les numéros et les dates de validation effacés, le fichier
	 *   et son empreinte SHA-256. Le fichier s'écrit d'abord dans `dir=`, relu et contrôlé par son empreinte ;
	 * - les écritures saisies dans OTF partent par les gestes du produit (deleteOperations()) ;
	 * - l'exercice vide se supprime par FinancialYearLib::delete().
	 * Un exercice qu'un import terminé a déposé clos (`financialYearStatus` CLOSED) se supprime comme un exercice ouvert :
	 * la clôture vient du fichier, et une clôture par OTF laisserait sa trace au journal (`validatedLog`).
	 * Chaque temps a sa transaction : une panne entre deux laisse l'exercice à moitié vidé, et le script se relance.
	 */
	public static function delete(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		$year = (string)($arguments['year'] ?? '');

		if($year === '') {
			throw new \Exception('Paramètre requis : year=<AAAA>');
		}

		$eFinancialYear = self::getByClosingYear($year);

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ne couvre '.$year);
		}

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'].' · '.$eFinancialYear['status']);
		$out(str_repeat('=', 78));

		// Un import déposé clos pose la clôture sans que OTF ait clôturé : `validatedLog` dit si OTF l'a fait
		$closed = ($eFinancialYear['status'] !== FinancialYear::OPEN or $eFinancialYear['closeDate'] !== NULL);
		$closedByImport = ($closed and \financialYear\Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereStatus(\financialYear\Import::DONE)
			->whereFinancialYearStatus(\financialYear\Import::CLOSED)
			->exists());

		if($closedByImport) {
			$out('  clos par l\'import du fichier, sans clôture par OTF');
		}

		$refusals = array_filter([
			'closed' => (int)($closed and $closedByImport === FALSE),
			// Le livre journal ne supprime rien sur un exercice clos : seules les lignes du fichier y partent, par leur retrait
			'closedOperations' => $closedByImport ? \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
				->count() : 0,
			'next' => (int)FinancialYearLib::getNextFinancialYear($eFinancialYear)->notEmpty(),
			'importPending' => \financialYear\Import::model()
				->whereFinancialYear($eFinancialYear)
				->whereStatus('IN', [\financialYear\Import::CREATED, \financialYear\Import::WAITING, \financialYear\Import::IN_PROGRESS, \financialYear\Import::FEEDBACK_TO_TREAT, \financialYear\Import::FEEDBACK_REQUESTED])
				->count(),
			'validatedByOtf' => \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereNumber('!=', NULL)
				->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
				->count(),
			'validatedLog' => \securing\Log::model()
				->whereEvent('IN', [\securing\LogSetting::EVENT_FINANCIAL_YEAR_LOCK, \securing\LogSetting::EVENT_FINANCIAL_YEAR_CLOSE, \securing\LogSetting::EVENT_FINANCIAL_YEAR_RECLOSE, \securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION])
				->where('JSON_EXTRACT(data, "$.financialYear.id") = '.(int)$eFinancialYear['id'])
				->count(),
			'archived' => \financialYear\Archive::model()
				->whereFinancialYear($eFinancialYear)
				->count(),
			'vatDeclaration' => \vat\Declaration::model()
				->whereFinancialYear($eFinancialYear)
				->whereStatus('!=', \vat\Declaration::DRAFT)
				->count(),
			'taxReturn' => \taxReturn\Deposit::model()
				->whereFinancialYear($eFinancialYear)
				->count(),
			'transmission' => (int)\company\TeletransmissionLib::hasForFinancialYear($eFinancialYear, FALSE),
		]);

		if($refusals !== []) {
			foreach($refusals as $code => $count) {
				$out('  ! '.$code.' '.$count);
			}
			throw new \Exception('L\'exercice #'.$eFinancialYear['id'].' ne peut pas être supprimé ('.implode(', ', array_keys($refusals)).') : rien n\'est supprimé.');
		}

		$dir = (string)($arguments['dir'] ?? '/tmp/'.$eStructure['id']);

		$cImport = \financialYear\Import::model()
			->select(['id', 'status', 'financialYearStatus', 'filename', 'content', 'rules', 'createdAt', 'updatedAt', 'financialYear' => FinancialYear::getSelection()])
			->whereFinancialYear($eFinancialYear)
			->whereStatus(\financialYear\Import::DONE)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cImport as $eImport) {

			$cOperation = self::getImportOperations($eImport, $eImport);

			$out('import #'.$eImport['id'].' du '.$eImport['createdAt'].' · '.$cOperation->count().' écritures');

			if($cOperation->empty()) {
				continue;
			}

			$sha256 = hash('sha256', $eImport['content']);
			$path = $dir.'/import-'.$eImport['id'].'.txt';

			$out('  fichier importé       '.$path.' · sha256 '.$sha256);

			if($write) {
				self::writeImportCopy($dir, $path, $eImport['content'], $sha256);
			}

			$eOperationTrace = \journal\Operation::model()
				->select([
					'nPiece' => new \Sql('COUNT(DISTINCT hash)', 'int'),
					'numberMin' => new \Sql('MIN(number)', 'int'),
					'numberMax' => new \Sql('MAX(number)', 'int'),
					'validatedFrom' => new \Sql('MIN(validatedAt)'),
					'validatedTo' => new \Sql('MAX(validatedAt)'),
				])
				->whereId('IN', $cOperation->getIds())
				->whereNumber('!=', NULL)
				->get();

			$out('  pièces validées       '.$eOperationTrace['nPiece'].' · numéros '.$eOperationTrace['numberMin'].' à '.$eOperationTrace['numberMax'].' · '.($eOperationTrace['validatedFrom'] === NULL ? 'sans date de validation' : 'validées du '.$eOperationTrace['validatedFrom'].' au '.$eOperationTrace['validatedTo']));

			$numberedLifted = [
				'nPiece' => $eOperationTrace['nPiece'],
				'numberMin' => $eOperationTrace['numberMin'],
				'numberMax' => $eOperationTrace['numberMax'],
				'validatedFrom' => $eOperationTrace['validatedFrom'],
				'validatedTo' => $eOperationTrace['validatedTo'],
				'filename' => $eImport['filename'],
				'sha256' => $sha256,
				'reason' => 'financial-year-delete',
			];

			self::removeImport($eImport, $cOperation, $write, $out, $numberedLifted, $closedByImport);

		}

		$out('écritures saisies dans OTF');

		self::deleteOperations($eFinancialYear, TRUE, ($write === FALSE), $write, $out, $year);

		if($write === FALSE) {
			$out('DRY-RUN : relancer avec write=1 pour supprimer l\'exercice #'.$eFinancialYear['id'].'.');
			return;
		}

		$eFinancialYear = FinancialYearLib::getById($eFinancialYear['id']);

		// Pas acceptDelete(), qui refuse un exercice clos : la clôture d'un import a été jugée plus haut, et
		// FinancialYearLib::delete() relit sous verrou les envois aux impôts
		$operations = \journal\OperationLib::countByFinancialYear($eFinancialYear);

		if($operations > 0) {
			throw new \Exception('L\'exercice #'.$eFinancialYear['id'].' porte encore '.$operations.' écriture(s) : il n\'est pas supprimé.');
		}

		FinancialYearLib::delete($eFinancialYear);

		$out('exercice #'.$eFinancialYear['id'].' supprimé.');

	}

	/**
	 * Rend à la saisie les écritures qu'un FEC a déposées validées dans un exercice ouvert, hors à-nouveaux, quand la
	 * structure établit qu'elle les avait laissées en brouillard dans le logiciel d'origine : elle n'y a validé ni clos
	 * aucune période de l'exercice (décidé le 2026-12-14). Le fichier porte un `EcritureNum` et une `ValidDate` sur
	 * chaque ligne, que l'import recopie, que la ligne ait été validée ou non. Une écriture en brouillard se modifie
	 * (BOI-BIC-DECLA-30-10-20-40, § 90) ; une écriture que l'utilisateur a validée ne se modifie plus, dans le
	 * logiciel d'origine comme dans OTF (PCG, art. 1031-3, et BOI-BIC-DECLA-30-10-20-40, § 110), et l'étape ne se joue
	 * pas pour elle. Ni une tenue sans cabinet ni une `ValidDate` égale à la date d'écriture ne prouvent le brouillard :
	 * le fait vient de la structure. Les à-nouveaux gardent leur numéro, ils reportent la clôture du logiciel
	 * d'origine (`\journal\Operation::getWriteRefusal()`), et OTF numérote la suite à partir du leur.
	 *
	 * Rien ne s'écrit tant qu'une raison tient, relue sous le verrou de l'exercice (OperationLib::unvalidateImported()) :
	 * un exercice clos ou suivi d'un autre, un import en cours, une écriture validée par OTF, une trace de
	 * verrouillage, de clôture ou de FEC sorti de OTF, une archive, une déclaration de TVA qui n'est plus un brouillon
	 * ou une ligne qui y est rattachée, une liasse déposée, un envoi aux impôts, ou des à-nouveaux dont les numéros ne
	 * se suivent pas à partir de 1, qui laisseraient un trou dans la suite que le FEC exporte. Le journal de sécurité,
	 * gardé dix ans, porte les numéros et les dates de validation retirés, les fichiers et leur empreinte SHA-256.
	 */
	public static function unvalidate(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		$year = (string)($arguments['year'] ?? '');

		if($year === '') {
			throw new \Exception('Paramètre requis : year=<AAAA>');
		}

		$eFinancialYear = self::getByClosingYear($year);

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ne couvre '.$year);
		}

		$out('Exercice #'.$eFinancialYear['id'].' du '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate'].' · '.$eFinancialYear['status']);
		$out(str_repeat('=', 78));

		$cOperation = \journal\Operation::model()
			->select(['id', 'hash', 'number', 'validatedAt'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
			->whereIsOpening(FALSE)
			->whereNumber('!=', NULL)
			->getCollection();

		if($cOperation->empty()) {
			$out('Aucune écriture importée validée hors à-nouveaux : rien à faire.');
			return;
		}

		$ids = $cOperation->getIds();

		$eOperationTrace = \journal\Operation::model()
			->select([
				'nPiece' => new \Sql('COUNT(DISTINCT hash)', 'int'),
				'numberMin' => new \Sql('MIN(number)', 'int'),
				'numberMax' => new \Sql('MAX(number)', 'int'),
				'validatedFrom' => new \Sql('MIN(validatedAt)'),
				'validatedTo' => new \Sql('MAX(validatedAt)'),
			])
			->whereId('IN', $ids)
			->get();

		$cImport = \financialYear\Import::model()
			->select(['id', 'filename', 'content'])
			->whereFinancialYear($eFinancialYear)
			->whereStatus(\financialYear\Import::DONE)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$imports = [];
		foreach($cImport as $eImport) {
			$imports[] = ['id' => $eImport['id'], 'filename' => $eImport['filename'], 'sha256' => hash('sha256', $eImport['content'])];
		}

		$out('écritures à rendre à la saisie  '.$cOperation->count().' lignes · '.$eOperationTrace['nPiece'].' pièces · numéros '.$eOperationTrace['numberMin'].' à '.$eOperationTrace['numberMax'].' · '.($eOperationTrace['validatedFrom'] === NULL ? 'sans date de validation' : 'validées du '.$eOperationTrace['validatedFrom'].' au '.$eOperationTrace['validatedTo']));
		$out('imports terminés de l\'exercice  '.implode(', ', array_map(fn(array $import) => '#'.$import['id'], $imports)));

		$refusals = fn() => self::getUnvalidateRefusals($eFinancialYear, $ids);

		$refused = $refusals();

		if($refused !== []) {
			foreach($refused as $code => $count) {
				$out('  ! '.$code.' '.$count);
			}
			throw new \Exception('Les écritures de l\'exercice #'.$eFinancialYear['id'].' gardent leur validation ('.implode(', ', array_keys($refused)).') : rien n\'est écrit.');
		}

		if($write === FALSE) {
			$out('DRY-RUN : relancer avec write=1 pour rendre ces '.$cOperation->count().' lignes à la saisie.');
			return;
		}

		$trace = fn() => \securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_UNVALIDATE, [
			'financialYear' => $eFinancialYear,
			'imports' => $imports,
			'nOperation' => $cOperation->count(),
			'nPiece' => $eOperationTrace['nPiece'],
			'numberMin' => $eOperationTrace['numberMin'],
			'numberMax' => $eOperationTrace['numberMax'],
			'validatedFrom' => $eOperationTrace['validatedFrom'],
			'validatedTo' => $eOperationTrace['validatedTo'],
		]);

		$refused = \journal\OperationLib::unvalidateImported($eFinancialYear, $ids, $refusals, $trace);

		if($refused !== []) {
			throw new \Exception('Les écritures de l\'exercice #'.$eFinancialYear['id'].' gardent leur validation ('.implode(', ', array_keys($refused)).'), relu sous verrou : rien n\'est écrit.');
		}

		FinancialYearLib::deleteCache($eStructure);

		$out($cOperation->count().' lignes rendues à la saisie. OTF les numérotera à la suite du numéro '.\journal\OperationLib::getLastValidationNumber($eFinancialYear).'.');

	}

	/**
	 * Ce qui ferme unvalidate(), chaque raison avec son nombre. `$ids` sont les lignes à rendre à la saisie.
	 */
	private static function getUnvalidateRefusals(FinancialYear $eFinancialYear, array $ids): array {

		// L'état relu, pas celui de l'appelant : ce contrôle se rejoue sous le verrou de l'exercice
		$eFinancialYearRead = FinancialYear::model()
			->select(['id', 'status', 'closeDate'])
			->whereId($eFinancialYear)
			->get();

		// Les numéros qui restent, à-nouveaux et lignes laissées de côté, doivent former la suite 1, 2, … sans trou
		$eOperationKept = \journal\Operation::model()
			->select([
				'nNumber' => new \Sql('COUNT(DISTINCT number)', 'int'),
				'numberMax' => new \Sql('MAX(number)', 'int'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereNumber('!=', NULL)
			->whereId('NOT IN', $ids)
			->get();

		return array_filter([
			'closed' => (int)($eFinancialYearRead['status'] !== FinancialYear::OPEN or $eFinancialYearRead['closeDate'] !== NULL),
			'next' => (int)FinancialYearLib::getNextFinancialYear($eFinancialYear)->notEmpty(),
			'importPending' => \financialYear\Import::model()
				->whereFinancialYear($eFinancialYear)
				->whereStatus('IN', [\financialYear\Import::CREATED, \financialYear\Import::WAITING, \financialYear\Import::IN_PROGRESS, \financialYear\Import::FEEDBACK_TO_TREAT, \financialYear\Import::FEEDBACK_REQUESTED])
				->count(),
			'validatedByOtf' => \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereNumber('!=', NULL)
				->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
				->count(),
			'numberGap' => (int)(($eOperationKept['numberMax'] ?? 0) !== $eOperationKept['nNumber']),
			'validatedLog' => \securing\Log::model()
				->whereEvent('IN', [\securing\LogSetting::EVENT_FINANCIAL_YEAR_LOCK, \securing\LogSetting::EVENT_FINANCIAL_YEAR_CLOSE, \securing\LogSetting::EVENT_FINANCIAL_YEAR_RECLOSE, \securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION])
				->where('JSON_EXTRACT(data, "$.financialYear.id") = '.(int)$eFinancialYear['id'])
				->count(),
			'archived' => \financialYear\Archive::model()
				->whereFinancialYear($eFinancialYear)
				->count(),
			'vatDeclaration' => \vat\Declaration::model()
				->whereFinancialYear($eFinancialYear)
				->whereStatus('!=', \vat\Declaration::DRAFT)
				->count(),
			'vatAttached' => \journal\Operation::model()
				->whereId('IN', $ids)
				->whereVatDeclaration('!=', NULL)
				->count(),
			'taxReturn' => \taxReturn\Deposit::model()
				->whereFinancialYear($eFinancialYear)
				->count(),
			'transmission' => (int)\company\TeletransmissionLib::hasForFinancialYear($eFinancialYear, FALSE),
		]);

	}

	/**
	 * La copie du fichier importé, écrite avant que son import s'efface avec l'exercice, puis relue : un fichier qui ne
	 * rend pas son empreinte arrête tout avant le premier effacement. Le répertoire est créé en 0700, ou refusé s'il
	 * est un lien.
	 */
	private static function writeImportCopy(string $dir, string $path, string $content, string $sha256): void {

		if(is_link($dir)) {
			throw new \Exception($dir.' est un lien : rien n\'est supprimé.');
		}

		if(is_dir($dir) === FALSE and mkdir($dir, 0700, TRUE) === FALSE) {
			throw new \Exception($dir.' ne se crée pas : rien n\'est supprimé.');
		}

		if(file_put_contents($path, $content) === FALSE or hash_file('sha256', $path) !== $sha256) {
			throw new \Exception($path.' ne rend pas l\'empreinte du fichier importé : rien n\'est supprimé.');
		}

	}

	/**
	 * Retire les écritures d'un import terminé et le passe retiré par ImportLib::withdraw(), le chemin du bouton de la
	 * page « Finir la reprise » : les rapprochements bancaires des lignes se défont, et ce qui ferme le bouton ferme
	 * aussi le script, exercice clôturé dans OTF puis rouvert compris (ImportLib::getWithdrawRefusals()).
	 */
	private static function removeImport(\financialYear\Import $eImport, \Collection $cOperation, bool $write, \Closure $out, array $numberedLifted = [], bool $closedByImport = FALSE): void {

		$eFinancialYear = $eImport['financialYear'];

		$refusals = \financialYear\ImportLib::getWithdrawRefusalsLifted(\financialYear\ImportLib::getWithdrawRefusals($eImport, $eFinancialYear, FinancialYearLib::getNextFinancialYear($eFinancialYear), $cOperation, \financialYear\ImportLib::getWithdrawCashflows($cOperation), closedByImport: $closedByImport), $numberedLifted);

		if($refusals !== []) {
			foreach($refusals as $code => $count) {
				$out('  ! '.$code.' '.$count);
			}
			throw new \Exception('L\'import #'.$eImport['id'].' ne peut pas être retiré ('.implode(', ', array_keys($refusals)).') : rien n\'est retiré.');
		}

		$out('  groupes à retirer     '.count(array_unique($cOperation->getColumn('hash'))));

		if($write === FALSE) {
			$out('DRY-RUN : relancer avec write=1 pour retirer les écritures de l\'import #'.$eImport['id'].'.');
			return;
		}

		$fw = new \FailWatch();

		$removed = \financialYear\ImportLib::withdraw($eImport, $cOperation, $numberedLifted, $closedByImport);

		$fw->validate(onKo: function() use($eImport) {
			throw new \Exception('L\'import #'.$eImport['id'].' a changé depuis la lecture, aucune écriture n\'est retirée.');
		});

		$out($removed.' écritures retirées, import #'.$eImport['id'].' retiré.');

	}

	/**
	 * Vide un exercice de ses écritures par les gestes du produit : une écriture née d'un rattachement bancaire part
	 * par « Supprimer les écritures » de son opération bancaire (OperationLib::unlinkCashflow()), et l'opération
	 * repasse en attente ; une écriture née d'un rapprochement ou saisie seule part depuis le livre journal
	 * (OperationLib::delete()). Une écriture saisie sans opération bancaire arrête tout, sauf avec `$alone`.
	 * `$withoutImported` laisse les lignes d'un import FEC, que leur retrait emporte (removeImport()).
	 */
	private static function deleteOperations(FinancialYear $eFinancialYear, bool $alone, bool $withoutImported, bool $write, \Closure $out, string $year): void {

		$cOperation = \journal\Operation::model()
			->select(['id', 'hash', 'date', 'accountLabel', 'type', 'amount', 'description'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, if: $withoutImported)
			->getCollection();

		$cOperationCashflow = \journal\OperationCashflow::model()
			->select(['operation', 'cashflow'])
			->whereOperation('IN', $cOperation)
			->getCollection();

		$operationIdsLinked = $cOperationCashflow->getColumnCollection('operation')->getIds();

		$cOperationAlone = $cOperation->find(fn($eOperation) => in_array($eOperation['id'], $operationIdsLinked) === FALSE);

		if($cOperationAlone->notEmpty()) {

			if($alone === FALSE) {
				throw new \Exception($cOperationAlone->count().' écriture(s) sans opération bancaire sur '.$year.' : '.implode(', ', $cOperationAlone->getIds()));
			}

			// Une pièce dont une ligne est rattachée part avec unlinkCashflow() plus bas : deleteByHash() en
			// emporterait la ligne rattachée sans rendre l'opération bancaire à l'attente.
			$hashesLinked = $cOperation->find(fn($eOperation) => in_array($eOperation['id'], $operationIdsLinked))->getColumn('hash');
			$hashesAlone = array_diff(array_unique($cOperationAlone->getColumn('hash')), $hashesLinked);

			foreach($hashesAlone as $hash) {

				$eOperation = \journal\OperationLib::getByHash($hash)->first();

				if($eOperation->acceptDelete() === FALSE) {
					throw new \Exception('Écritures '.$hash.' : elles ne se suppriment pas depuis le livre journal');
				}

				if($write) {
					\journal\OperationLib::delete($eOperation);
				}

			}

			$out('  '.count($hashesAlone).' pièce(s) saisie(s) sans opération bancaire '.($write ? 'supprimée(s)' : 'à supprimer'));

		}

		$cCashflow = \bank\CashflowLib::getByIds($cOperationCashflow->getColumnCollection('cashflow')->getIds(), sort: ['date' => SORT_ASC], index: 'id');

		foreach($cCashflow as $eCashflow) {

			if($eCashflow->acceptDeallocate()) {

				$cOperationGroup = \journal\OperationLib::getOperationsForUnlink($eCashflow);

				$out('  opération bancaire #'.$eCashflow['id'].' du '.$eCashflow['date'].'  '.self::money($eCashflow['amount']).'  '.$cOperationGroup->count().' écriture(s) '.($write ? 'supprimée(s)' : 'à supprimer').', repasse en attente');

				if($write) {
					\journal\OperationLib::unlinkCashflow($eCashflow, 'delete');
				}

				continue;

			}

			// Des écritures nées d'un rapprochement (une facture, une vente, une pièce de caisse,
			// importés par la précomptabilité) ne se retirent pas depuis l'opération bancaire,
			// acceptDeallocate() les écartant : l'écran les supprime depuis le livre journal
			// (journal/operation.p.php, doDelete). L'opération repasse en attente, le rapprochement
			// reste et perd son accountingHash (replaceAccountingHash()), donc la précomptabilité le
			// repropose à l'import dans la nouvelle tenue (chez une structure, trois paiements de factures).
			$operationIds = $cOperationCashflow
				->find(fn($eOperationCashflow) => $eOperationCashflow['cashflow']->is($eCashflow))
				->getColumnCollection('operation')
				->getIds();

			$hashes = array_unique($cOperation->find(fn($eOperation) => in_array($eOperation['id'], $operationIds))->getColumn('hash'));

			foreach($hashes as $hash) {

				$eOperation = \journal\OperationLib::getByHash($hash)->first();

				if($eOperation->acceptDelete() === FALSE) {
					throw new \Exception('Opération bancaire #'.$eCashflow['id'].' : ses écritures ne se suppriment ni depuis l\'opération ni depuis le livre journal');
				}

				$out('  opération bancaire #'.$eCashflow['id'].' du '.$eCashflow['date'].'  '.self::money($eCashflow['amount']).'  écritures '.$hash.' '.($write ? 'supprimées' : 'à supprimer').' depuis le livre journal, le rapprochement reste');

				if($write) {
					\journal\OperationLib::delete($eOperation);
				}

			}

		}

	}

	public static function status(\structure\Structure $eStructure, array $arguments, bool $write, \Closure $out): void {

		if($eStructure->hasAccounting()) {
			self::statusAccounting($out);
		} else {
			$out(str_repeat('=', 78));
			$out('comptabilité non activée');
		}

		$save = $arguments['save'] ?? NULL;
		$expected = $arguments['expected'] ?? NULL;

		if($save === NULL and $expected === NULL) {
			return;
		}

		$current = \help\FingerprintLib::compute();

		$out(str_repeat('-', 78));
		$out('empreinte de l\'existant : '.substr(md5(json_encode($current)), 0, 12).' · '.count($current).' tables · '.array_sum(array_map(fn($table) => count($table['rows']), $current)).' lignes');

		if($save !== NULL) {

			if(file_put_contents($save, json_encode($current)) === FALSE) {
				throw new \Exception('Empreinte impossible à écrire : '.$save);
			}

			$out('empreinte enregistrée dans '.$save);

		}

		if($expected !== NULL) {

			if(is_readable($expected) === FALSE) {
				throw new \Exception('Empreinte illisible : '.$expected);
			}

			$differences = \help\FingerprintLib::compare(json_decode(file_get_contents($expected), TRUE), $current);

			if($differences === []) {
				$out('empreinte identique à celle de la répétition ('.$expected.')');
				return;
			}

			$out('ÉCHEC : l\'existant a bougé depuis la copie de répétition');

			foreach($differences as $difference) {
				$out('  '.$difference);
			}

			throw new \Exception('Existant différent de la répétition : reprendre une copie de la prod et répéter avant de lancer.');

		}

		return;

	}

}
?>
