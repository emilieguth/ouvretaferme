<?php
namespace company;

/**
 * La réinitialisation de la comptabilité : tout ce que la structure y a saisi s'efface, et elle
 * repart du démarrage, la comptabilité toujours activée.
 *
 * Chaque méthode lit la base de la structure connectée : la page l'a ouverte avant, et une ouverture
 * ici jouerait la migration de la base, dont le DDL validerait la transaction en cours.
 */
class ResetLib {

	/**
	 * Les raisons qui ferment le geste : il ne s'ouvre que tant que rien n'est validé ni déclaré, et que
	 * l'équipe ne reprend pas la comptabilité de la structure. Elles se rangent par exercice, chacun
	 * avec les siennes (`resetRefusals`), puis viennent les dépôts de liasse dont l'exercice a disparu et
	 * la demande d'aide, qui ne dépendent d'aucun. La caisse validée ne ferme rien : son cahier est gardé
	 * (`getRegisters()`).
	 *
	 * `$withValidatedOperations` lève la raison des écritures validées pour la seule réinitialisation que
	 * l'équipe a jouée en ligne de commande (`migration/2026-11-19-reinitialisation-2756.md`), jamais pour l'écran. Elle ne
	 * lève que les écritures validées hors de OTF, recopiées validées d'un FEC importé : une écriture que OTF
	 * a validée reste intangible (PCG, art. 1031-3). Elle ajoute deux raisons, qui ne dépendent d'aucun exercice :
	 * une trace de validation par OTF au journal de sécurité (verrouillage, clôture qui fige la chronologie
	 * selon PCG, art. 1031-4, FEC sorti de OTF), et tout envoi aux impôts.
	 */
	public static function fillRefusals(\structure\Structure $eStructure, bool $withValidatedOperations = FALSE): void {

		$eStructure['accountingResetRefusals'] = self::getRefusals($eStructure, lock: FALSE, withValidatedOperations: $withValidatedOperations);

	}

	/**
	 * Dans la transaction du geste, les lectures verrouillent ce qu'elles lisent jusqu'au COMMIT, et
	 * personne ne valide ni ne déclare entre le contrôle et l'effacement. Pour l'affichage, elles ne
	 * verrouillent pas : une lecture verrouillante attend les verrous des autres, et la page attendrait
	 * la fin d'un import ou d'une clôture en cours.
	 */
	private static function getRefusals(\structure\Structure $eStructure, bool $lock, bool $withValidatedOperations): array {

		$refusals = [];

		// Un import écrit dans la comptabilité que le geste efface, et le reprendrait ensuite sur des lignes
		// disparues. Il se lit avant l'exercice, qu'il crée ou complète : un import validé pendant l'attente
		// du verrou a alors déjà écrit ses exercices, que la lecture suivante voit
		$eImport = self::lockIf(\financialYear\Import::model(), $lock)
			->select('status')
			->whereStatus('IN', [\financialYear\Import::CREATED, \financialYear\Import::WAITING, \financialYear\Import::IN_PROGRESS, \financialYear\Import::FEEDBACK_TO_TREAT, \financialYear\Import::FEEDBACK_REQUESTED])
			->get();

		if($eImport->notEmpty()) {
			$refusals['import'] = $eImport['status'];
		}

		// Une tâche réservée lit déjà ce que le geste efface, et l'écrirait de nouveau après lui. La lecture ne
		// filtre que par la structure, et l'action et l'état se trient ici : un filtre sur l'état laisse le
		// moteur passer par l'index de l'état, et le verrou porterait alors sur les tâches de tout le parc
		$taskActions = self::getTaskActions();

		$tasksRunning = self::lockIf(\queue\Task::model(), $lock)
			->select(['action', 'status'])
			->whereReference($eStructure['id'])
			->getCollection()
			->find(fn(\queue\Task $eTask) => (
				$eTask['status'] === \queue\Task::RUNNING and
				in_array($eTask['action'], $taskActions)
			))
			->count();

		if($tasksRunning > 0) {
			$refusals['task'] = $tasksRunning;
		}

		$cFinancialYear = self::lockIf(\financialYear\FinancialYear::model(), $lock)
			->select(['id', 'startDate', 'endDate', 'closeDate'])
			->sort(['startDate' => SORT_ASC])
			->getCollection(index: 'id');

		$operations = self::lockIf(\journal\Operation::model(), $lock)
			->select(['financialYear', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereNumber('!=', NULL)
			// Seul l'import FEC finit un hash par sa lettre, mais une ligne importée sans numéro puis validée par
			// OTF la garde : c'est la trace de cette validation au journal (`validatedLog`) qui la retient
			->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, if: $withValidatedOperations)
			->group('financialYear')
			->getCollection(NULL, NULL, 'financialYear')
			->makeArray(fn($eOperation) => $eOperation['count'], preserveKeys: TRUE);

		$declarations = self::lockIf(\vat\Declaration::model(), $lock)
			->select(['financialYear', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereStatus('!=', \vat\Declaration::DRAFT)
			->group('financialYear')
			->getCollection(NULL, NULL, 'financialYear')
			->makeArray(fn($eDeclaration) => $eDeclaration['count'], preserveKeys: TRUE);

		// Un envoi se garde dix ans et désigne sa déclaration, même rejeté et resté brouillon (R-15, R-99).
		// Les envois se lisent à part : une sous-requête d'une lecture verrouillée rend l'instantané de la
		// transaction, et manquerait l'envoi validé pendant l'attente du verrou
		$declarationsSent = TeletransmissionLib::getSentDeclarations($lock);

		if($declarationsSent === []) {
			$transmissions = [];
		} else {
			$transmissions = self::lockIf(\vat\Declaration::model(), $lock)
				->select(['financialYear', 'count' => new \Sql('COUNT(*)', 'int')])
				->whereId('IN', $declarationsSent)
				->group('financialYear')
				->getCollection(NULL, NULL, 'financialYear')
				->makeArray(fn($eDeclaration) => $eDeclaration['count'], preserveKeys: TRUE);
		}

		// Une liasse envoyée se garde comme un envoi de TVA, et désigne son exercice (R-107)
		$taxReturns = TeletransmissionLib::countTaxReturnsByFinancialYear($lock);

		// Une liasse retirée a été déposée : le dépôt reste une trace chez l'administration, même quand son
		// exercice n'existe plus, et il ferme alors le geste par sa date, la seule chose qu'il porte encore
		$cDeposit = self::lockIf(\taxReturn\Deposit::model(), $lock)
			->select(['financialYear', 'depositedOn'])
			->sort(['depositedOn' => SORT_ASC])
			->getCollection();

		$deposits = [];
		$depositsOutside = [];

		foreach($cDeposit as $eDeposit) {

			if($cFinancialYear->offsetExists($eDeposit['financialYear']['id'])) {
				$deposits[] = $eDeposit['financialYear']['id'];
			} else {
				$depositsOutside[] = $eDeposit['depositedOn'];
			}

		}

		$cFinancialYearRefused = new \Collection();

		foreach($cFinancialYear as $eFinancialYear) {

			$id = $eFinancialYear['id'];

			$reasons = array_filter([
				'closed' => ($eFinancialYear['closeDate'] !== NULL),
				'deposit' => in_array($id, $deposits),
				'operations' => $operations[$id] ?? 0,
				'declarations' => $declarations[$id] ?? 0,
				'transmissions' => $transmissions[$id] ?? 0,
				'taxReturns' => $taxReturns[$id] ?? 0,
			]);

			if($reasons !== []) {
				$eFinancialYear['resetRefusals'] = $reasons;
				$cFinancialYearRefused[$id] = $eFinancialYear;
			}

		}

		if($cFinancialYearRefused->notEmpty()) {
			$refusals['cFinancialYear'] = $cFinancialYearRefused;
		}

		if($depositsOutside !== []) {
			$refusals['depositsOutside'] = $depositsOutside;
		}

		// Une déclaration des honoraires déposée ne s'efface jamais (décidé le 2026-11-30). Elle porte une année civile,
		// pas un exercice, et ferme donc le geste par son année. Un brouillon s'efface avec le module
		$feesDeclared = self::lockIf(\fees\Declaration::model(), $lock)
			->select('year')
			->whereStatus(\fees\Declaration::DECLARED)
			->sort(['year' => SORT_ASC])
			->getColumn('year');

		if($feesDeclared !== []) {
			$refusals['feesDeclared'] = $feesDeclared;
		}

		if($withValidatedOperations) {

			// La trace reste quand les numéros ont disparu, et un FEC sorti de OTF a pu servir de livre qui fait foi
			$events = self::lockIf(\securing\Log::model(), $lock)
				->select('event')
				->whereEvent('IN', [\securing\LogSetting::EVENT_FINANCIAL_YEAR_LOCK, \securing\LogSetting::EVENT_FINANCIAL_YEAR_CLOSE, \securing\LogSetting::EVENT_FINANCIAL_YEAR_RECLOSE, \securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION])
				->group('event')
				->getColumn('event');

			if($events !== []) {
				$refusals['validatedLog'] = $events;
			}

			if(TeletransmissionLib::hasAny($lock)) {
				$refusals['transmission'] = TRUE;
			}

		}

		// L'équipe écrit dans la comptabilité de la structure pendant qu'elle en reprend les fichiers, et
		// une demande qui attend la réponse de la structure reprend là où l'équipe l'a laissée
		$eAccountingHelp = self::lockIf(AccountingHelp::model(), $lock)
			->select('status')
			->whereStructure($eStructure)
			->whereStatus('IN', [AccountingHelp::PROCESSING, AccountingHelp::INCOMPLETE])
			->get();

		if($eAccountingHelp->notEmpty()) {
			$refusals['help'] = $eAccountingHelp['status'];
		}

		return $refusals;

	}

	/**
	 * Les tâches de la file qui servent la comptabilité effacée : un import et son rapprochement, un
	 * relevé, une pièce, une suggestion, un document, un contrôle ou un import de l'équipe. Les autres
	 * tâches de la structure restent : une notification qui relit un relevé effacé se tait faute de le
	 * trouver, et le numéro qu'elle cite ne sera repris par aucun relevé, la table se vidant par `DELETE`
	 * et non par `TRUNCATE`.
	 */
	private static function getTaskActions(): array {

		return [
			\financialYear\ImportLib::TREAT,
			\financialYear\ImportLib::ATTACH,
			\financialYear\DocumentLib::GENERATE,
			\bank\StatementReadLib::TREAT,
			\proof\ReadLib::TREAT,
			\proof\MatchLib::TREAT,
			\proof\MatchLib::THIRD_PARTIES,
			\proof\BankStatementLib::TREAT,
			\preaccounting\SuggestionLib::RECONCILIATE,
		];

	}

	/**
	 * Les modules que le geste vide en entier : ceux des paquets comptables de la base de la structure,
	 * hors des paquets et des modules gardés. Publique pour `ResetModuleSentinel`, qui confronte la liste
	 * à ce que chaque module déclare.
	 */
	public static function getModulesEmptied(array $packagesKept, array $modulesKept): array {

		$modules = [];

		foreach(\structure\StructureLib::getModuleNames() as $class) {

			[$package] = explode('\\', $class);

			if(
				in_array($package, \structure\StructureSetting::getAccountingPackages()) and
				in_array($package, $packagesKept) === FALSE and
				in_array($class, $modulesKept) === FALSE
			) {
				$modules[] = $class;
			}

		}

		return $modules;

	}

	private static function lockIf(\ModuleModel $model, bool $lock): \ModuleModel {

		return $lock ? $model->option('for-update') : $model;

	}

	/**
	 * Les cahiers de caisse, chacun avec ce qu'il porte. Un cahier qui a une opération validée n'est pas
	 * vidable : une opération validée ne se supprime plus, ni depuis le cahier ni par ce geste. Son solde
	 * initial n'en est pas une : le cahier naît avec lui, et il ne passe jamais en comptabilité. Sous verrou
	 * dans le geste, comme le refus.
	 *
	 * Un cahier vidable ne porte que son solde initial et des brouillons.
	 */
	private static function getRegisters(bool $lock): \Collection {

		$cRegister = self::lockIf(\cash\Register::model(), $lock)
			->select(\cash\Register::getSelection())
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		// Les statuts et les sources se lisent par leur valeur en base, celle que porte la constante. Un solde
		// initial et ses corrections ne passent jamais en comptabilité (`ResumeLib::filterCash()`) : ils ne datent pas
		// la première opération validée. Les lignes ne se comptent que pour un cahier qui existe : un cahier supprimé laisse
		// les siennes (`RegisterLib::delete()`)
		$cCash = self::lockIf(\cash\Cash::model(), $lock)
			->select([
				'register',
				'nValid' => new \Sql('SUM(status = "'.\cash\Cash::VALID.'")', 'int'),
				'nInitial' => new \Sql('SUM(status = "'.\cash\Cash::VALID.'" AND source = "'.\cash\Cash::INITIAL.'")', 'int'),
				'nDraft' => new \Sql('SUM(status = "'.\cash\Cash::DRAFT.'")', 'int'),
				'firstValid' => new \Sql('MIN(IF(status = "'.\cash\Cash::VALID.'" AND source NOT IN ("'.join('", "', \cash\CashSetting::SOURCES_OUTSIDE_ACCOUNTING).'"), date, NULL))'),
				'firstDraft' => new \Sql('MIN(IF(status = "'.\cash\Cash::DRAFT.'", date, NULL))'),
				'nCashflow' => new \Sql('SUM(cashflow IS NOT NULL)', 'int'),
				'nImported' => new \Sql('SUM(accountingHash IS NOT NULL)', 'int'),
			])
			->whereRegister('IN', $cRegister)
			->whereStatus('!=', \cash\Cash::DELETED)
			->group('register')
			->getCollection(NULL, NULL, 'register');

		$properties = ['nValid', 'nInitial', 'nDraft', 'firstValid', 'firstDraft', 'nCashflow', 'nImported'];

		// Un cahier sans ligne n'apparaît pas dans le compte groupé
		foreach($cRegister as $eRegister) {
			$eRegister->merge(['nValid' => 0, 'nInitial' => 0, 'nDraft' => 0, 'firstValid' => NULL, 'firstDraft' => NULL, 'nCashflow' => 0, 'nImported' => 0]);
		}

		foreach($cCash as $eCash) {
			$cRegister[$eCash['register']['id']]->merge($eCash->extracts($properties));
		}

		foreach($cRegister as $eRegister) {
			$eRegister['nCash'] = $eRegister['nValid'] + $eRegister['nDraft'];
			$eRegister['isEmptiable'] = ($eRegister['nValid'] === $eRegister['nInitial']);
		}

		return $cRegister;

	}

	/**
	 * Ce que le geste efface, compté pour la pesée. Un cahier qui n'est pas vidable est gardé quoi qu'on
	 * réponde, et la pesée ne compte que ce qui est sûr : ses opérations, et ce qui en sera coupé.
	 */
	public static function getSummary(\structure\Structure $eStructure): array {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		foreach($cFinancialYear as $eFinancialYear) {
			$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);
		}

		$summary = [
			'cFinancialYear' => $cFinancialYear,
			'nFinancialYear' => $cFinancialYear->count(),
			'nOperation' => array_sum($cFinancialYear->getColumn('nOperation')),
			'nPattern' => \journal\Pattern::model()->count(),
			'nAccountCustom' => \account\Account::model()
				->whereCustom(TRUE)
				->whereStatus('!=', \account\Account::DELETED)
				->count(),
			'nBankAccount' => \bank\BankAccount::model()->count(),
			'nCashflow' => \bank\Cashflow::model()
				->whereStatus('!=', \bank\Cashflow::DELETED)
				->count(),
			'nRegister' => \cash\Register::model()->count(),
			'nProof' => \proof\Proof::model()
				->whereStatus(\proof\Proof::ACTIVE)
				->count(),
			'nAsset' => \asset\Asset::model()->count(),
			'nPdf' => \financialYear\Pdf::model()->count(),
			'nPayment' => \payment\Payment::model()
				->whereStructure($eStructure)
				->whereAccountingHash('!=', NULL)
				->count(),
			'nSale' => \selling\Sale::model()
				->whereStructure($eStructure)
				->whereAccountingHash('!=', NULL)
				->count(),
			'nInvoice' => \selling\Invoice::model()
				->whereStructure($eStructure)
				->whereAccountingHash('!=', NULL)
				->count(),
		];

		$cRegister = self::getRegisters(lock: FALSE);

		$cRegisterKept = $cRegister->find(fn($eRegister) => $eRegister['isEmptiable'] === FALSE);

		$summary['cRegisterKept'] = $cRegisterKept;
		$summary['cRegisterEmptiable'] = $cRegister->find(fn($eRegister) => $eRegister['isEmptiable']);
		$summary['nCashKept'] = array_sum($cRegisterKept->getColumn('nCash'));
		$summary['nCashKeptCashflow'] = array_sum($cRegisterKept->getColumn('nCashflow'));
		// Une opération importée d'un cahier désactivé sort de la comptabilité et n'y revient plus
		// (`CashLib::whereForAccounting()`) : elle a sa phrase, et ne se compte pas avec ce qui sera de nouveau à importer
		$summary['nCashImported'] = array_sum($cRegisterKept->find(fn($eRegister) => $eRegister['status'] === \cash\Register::ACTIVE)->getColumn('nImported'));
		$summary['nCashInactive'] = array_sum($cRegisterKept->find(fn($eRegister) => $eRegister['status'] === \cash\Register::INACTIVE)->getColumn('nImported'));

		// Les brouillons d'un cahier gardé comptent : validés plus tard, ils ne passeront pas plus en
		// comptabilité s'ils sont datés d'avant le nouvel exercice. La pesée ne compte que les cahiers gardés
		// quelle que soit la réponse
		$firsts = array_filter(array_merge($cRegisterKept->getColumn('firstValid'), $cRegisterKept->getColumn('firstDraft')));
		$summary['firstCashKept'] = ($firsts === []) ? NULL : min($firsts);

		// La pesée donne sa raison à chaque cahier gardé, une phrase par raison. Les opérations validées se
		// comptent sans le solde initial, que l'utilisateur n'a pas saisi comme une opération
		$cRegisterKeptByValid = $cRegisterKept->find(fn($eRegister) => $eRegister['nValid'] > $eRegister['nInitial']);

		$summary['cRegisterKeptByValid'] = $cRegisterKeptByValid;
		$summary['nCashKeptByValid'] = array_sum($cRegisterKeptByValid->getColumn('nCash'));
		$summary['nCashValidKeptByValid'] = array_sum($cRegisterKeptByValid->getColumn('nValid')) - array_sum($cRegisterKeptByValid->getColumn('nInitial'));

		$summary['configurationSet'] = self::getConfigurationSet($eStructure);

		$summary['nImported'] = $summary['nPayment'] + $summary['nSale'] + $summary['nInvoice'] + $summary['nCashImported'];

		// Les trames ne comptent pas : elles sont posées avec l'exercice, une structure qui n'a rien
		// saisi en a donc toujours
		$summary['isEmpty'] = (
			$summary['nOperation'] === 0 and
			$summary['nAccountCustom'] === 0 and
			$summary['nBankAccount'] === 0 and
			$summary['nRegister'] === 0 and
			$summary['nProof'] === 0 and
			$summary['nAsset'] === 0 and
			$summary['nPdf'] === 0 and
			$summary['nImported'] === 0
		);

		return $summary;

	}

	/**
	 * Les réglages que la structure a faits, chacun nommé par une clé : ceux dont une valeur s'écarte du
	 * défaut du schéma, que `ConfigurationLib::getByStructure()` rend aussi quand rien n'a été enregistré.
	 * Les seuils des justificatifs et l'activité annexe ne comptent que là où leur porte est ouverte, seul
	 * endroit où l'utilisateur les voit.
	 */
	private static function getConfigurationSet(\structure\Structure $eStructure): array {

		$eConfiguration = $eStructure->conf(\account\Configuration::class);

		$isSet = fn(string $property) => ($eConfiguration[$property] !== \account\Configuration::model()->getDefaultValue($property));

		$configurationSet = [];

		if($isSet('profileAccountNumber')) {
			$configurationSet[] = 'profileAccountNumber';
		}

		if($isSet('reconciliationDifferenceAmountMax')) {
			$configurationSet[] = 'reconciliation';
		}

		if(
			$eStructure->acceptProof() and
			($isSet('proofMissingThreshold') or $isSet('proofAccountShare') or $isSet('proofAccountAmount'))
		) {
			$configurationSet[] = 'proofThresholds';
		}

		if(\account\Account::isAncillaryOpen() and $isSet('hasAncillaryActivity')) {
			$configurationSet[] = 'ancillaryActivity';
		}

		return $configurationSet;

	}

	/**
	 * Vide les modules de la comptabilité, sauf `$modulesKept`, et défait les liens que la base
	 * commune garde vers eux, en une transaction : les deux bases sont sur le même serveur, dont la
	 * connexion porte une seule pile de transactions (`Module::db()`). Les cahiers de caisse vidés sont
	 * ceux de `$registersEmptied`, la réponse « non » à leur question, qui sont encore vidables : tous les
	 * autres sont gardés.
	 *
	 * Les tables se vident par `DELETE` et non par `TRUNCATE`, qui validerait la transaction et
	 * remettrait les compteurs à zéro : une ligne de caisse ou un justificatif créé ensuite reprendrait
	 * le numéro d'une ligne effacée, que les signatures et le registre des justificatifs citent encore.
	 * Les liens de la base commune se défont par une écriture par table, bornée par la structure, et non
	 * ligne à ligne par le Lib de chaque module : ces Lib portent les règles du geste sur un document,
	 * pas celles d'une comptabilité effacée en entier. Écart à l'écriture par le Lib décidé
	 * pour ce seul geste (13/10/2026).
	 *
	 * Les numéros de compte que le plan retrouvé ne portera pas se retirent des fiches qui les citent
	 * (`removeAccountNumbers()`), eux par le Lib de chaque module propriétaire : ce sont des valeurs de
	 * ces fiches et non des liens vers des lignes effacées. Chaque Lib les retire en une écriture de masse,
	 * sauf les comptes choisis par nature, dont la ligne n'existe que pour porter le numéro et s'efface
	 * donc par le Lib, ligne à ligne, bornée par la structure en base commune.
	 */
	public static function reset(\structure\Structure $eStructure, array $modulesKept, array $registersEmptied = [], bool $withValidatedOperations = FALSE, array $validatedTrace = []): void {

		$eStructure->expects(['id']);

		// Les deux bases sont sur le même serveur : une seule transaction les couvre, et une panne au milieu
		// ne laisse ni une comptabilité à moitié vidée ni des liens défaits vers des lignes encore là
		\journal\Operation::model()->beginTransaction();

		try {

			// Le verrou sur la structure range à la suite deux gestes lancés ensemble, le second trouvant la
			// comptabilité déjà vide
			\structure\Structure::model()
				->select('id')
				->whereId($eStructure)
				->getForUpdate();

			// Le refus lu par la page date d'avant la transaction. Sous REPEATABLE READ, une lecture simple
			// rendrait l'instantané de la première lecture, alors que `DELETE` efface la dernière version
			// validée : tout ce que le geste lit avant d'effacer se lit donc sous verrou
			if(self::getRefusals($eStructure, lock: TRUE, withValidatedOperations: $withValidatedOperations) !== []) {
				throw new \FailAction('company\\Reset::closed');
			}

			$cFinancialYear = \financialYear\FinancialYear::model()
				->select(['id', 'plan', 'startDate'])
				->option('for-update')
				->getCollection();

			// Un cahier n'est vidé que sur la réponse à sa question. Celui qui a reçu une opération validée
			// depuis l'affichage n'est plus vidable, et il est gardé. Un identifiant posté qui n'est pas un cahier
			// de la structure ne vide rien
			$cRegisterKept = new \Collection();
			$cRegisterEmptied = new \Collection();

			foreach(self::getRegisters(lock: TRUE) as $id => $eRegister) {

				if($eRegister['isEmptiable'] and in_array($id, $registersEmptied)) {
					$cRegisterEmptied[$id] = $eRegister;
				} else {
					$cRegisterKept[$id] = $eRegister;
				}

			}

			self::markCashAsDeleted($cRegisterEmptied);

			$log = [
				'nFinancialYear' => $cFinancialYear->count(),
				'nOperation' => \journal\Operation::model()
					->option('for-update')
					->count(),
				'nOperationValidated' => \journal\Operation::model()
					->whereNumber('!=', NULL)
					->option('for-update')
					->count(),
				'keepConfiguration' => in_array(\account\Configuration::class, $modulesKept),
				'nRegisterKept' => $cRegisterKept->count(),
				'validatedLifted' => $withValidatedOperations ? self::getValidatedTrace($validatedTrace) : NULL,
				'cashInactive' => self::getCashInactiveTrace($cRegisterKept),
			];

			// Un fichier déposé entre la lecture des hash et l'effacement perdrait sa ligne en gardant son
			// média actif
			$hashes = [
				'proof' => \proof\File::model()
					->whereHash('!=', NULL)
					->option('for-update')
					->getColumn('hash'),
				'bank' => \bank\Import::model()
					->whereHash('!=', NULL)
					->option('for-update')
					->getColumn('hash'),
				'pdf' => \financialYear\PdfContent::model()
					->whereHash('!=', NULL)
					->option('for-update')
					->getColumn('hash'),
			];

			// Les règlements que l'import d'une ligne du cahier ou d'une cagnotte a dits intégrés sans leur poser
			// d'empreinte, lus avant que les lignes s'effacent avec le paquet de la caisse
			$cPaymentExternal = \preaccounting\ImportLib::getPaymentsByExternal($eStructure, NULL);

			if(in_array(\account\Configuration::class, $modulesKept)) {
				\account\ConfigurationLib::dissociateBankAccounts();
			}

			// Un cahier gardé garde tout ce que porte le paquet de la caisse, archives comprises : le paquet
			// ne se vide plus en entier, chaque cahier vidé s'efface avec ses lignes
			$packagesKept = $cRegisterKept->empty() ? [] : ['cash'];

			// Le mandat et les envois aux impôts ne sont pas des écritures : ils se gardent dix ans (R-15), et la
			// remise à zéro est refusée tant qu'un envoi existe (R-99)
			$packagesKept[] = 'edi';

			foreach(self::getModulesEmptied($packagesKept, $modulesKept) as $class) {
				('\\'.$class)::model()
					->all()
					->delete();
			}

			// Les modes reçus sont mémoïsés par structure : le paquet vidé en entier les emporte sans passer par leur Lib
			\cash\RegisterMethodLib::deleteCache();

			\invoicing\Invoicing::model()
				->whereAccountingHash('!=', NULL)
				->update(['accountingHash' => NULL]);

			// Les emprunts ne sont pas de la comptabilité et restent, sans les comptes bancaires effacés
			\loan\LoanLib::detachBankAccounts();

			CompanyLib::copyJournalCodes();

			if($cRegisterKept->notEmpty()) {
				self::resetCash($cRegisterEmptied);
				self::unlinkCashKept($cRegisterKept);
			}

			self::unlinkCash($eStructure, $cRegisterKept, $cRegisterEmptied);
			self::unlinkCommon($eStructure, $cPaymentExternal);

			$log['nHelpDeleted'] = self::deleteHelp($eStructure);
			$log['nTaskDeleted'] = self::deleteTasks($eStructure);

			$log['nNatureAccountDeleted'] = self::removeAccountNumbers($eStructure, self::getClassesKept($cFinancialYear, $cRegisterKept), in_array(\account\Configuration::class, $modulesKept));

			\structure\FeatureLib::updateFeature($eStructure, 'hasFinancialYears', FALSE);
			\structure\FeatureLib::updateFeature($eStructure, 'hasEnableBanking', FALSE);

			ProofRegisterLib::synchronizeStructure($eStructure);

			foreach($hashes['proof'] as $hash) {
				new \media\ProofFileLib()->deleteByHash($hash);
			}

			foreach($hashes['bank'] as $hash) {
				new \media\BankStatementLib()->deleteByHash($hash);
			}

			foreach($hashes['pdf'] as $hash) {
				new \media\FinancialYearPdfLib()->deleteByHash($hash);
			}

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNTING_RESET, $log);

		} catch(\Throwable $e) {
			\journal\Operation::model()->rollBack();
			throw $e;
		}

		\journal\Operation::model()->commit();

		\media\MediaLib::deleteFiles();

		\structure\FeatureLib::forget($eStructure);

		\financialYear\FinancialYearLib::deleteCache($eStructure);
		\account\ConfigurationLib::forget(\structure\Structure::getConnected());
		\journal\JournalCodeLib::clearCache();
		\asset\ExpenseLib::emptyCache();

		foreach($cFinancialYear as $eFinancialYear) {
			\account\AccountLib::emptyCache($eStructure, $eFinancialYear);
		}

	}

	/**
	 * Ce que le journal du geste garde des écritures validées effacées, conservé dix ans avec lui
	 * (`LogSetting::LOG_RETENTION_LEGAL`) : les pièces, leurs numéros et leurs dates de validation, les fichiers
	 * importés qui les portaient, puis ce que l'appelant seul connaît (`$validatedTrace`), les fichiers écrits
	 * avant l'effacement et la demande de la structure. Lu sous verrou, comme tout ce que le geste lit avant
	 * d'effacer.
	 */
	private static function getValidatedTrace(array $validatedTrace): array {

		$eOperation = \journal\Operation::model()
			->select([
				'nPiece' => new \Sql('COUNT(DISTINCT hash)', 'int'),
				'numberMin' => new \Sql('MIN(number)', 'int'),
				'numberMax' => new \Sql('MAX(number)', 'int'),
				'validatedFrom' => new \Sql('MIN(validatedAt)'),
				'validatedTo' => new \Sql('MAX(validatedAt)'),
			])
			->whereNumber('!=', NULL)
			->option('for-update')
			->get();

		$imports = \financialYear\Import::model()
			->select(['id', 'filename', 'status', 'createdAt'])
			->option('for-update')
			->getCollection()
			->makeArray(fn($eImport) => $eImport->extracts(['id', 'filename', 'status', 'createdAt']));

		// Le fondement de la levée, tranché le 2026-11-19 : une copie importée par FEC ne devient pas un
		// enregistrement du livre-journal de OTF, celui qui fait foi est l'enregistrement du logiciel d'origine
		$ruling = [
			'ruling' => 'imported-copy-not-journal-entry',
			'ruledOn' => '2026-11-19',
		];

		return $eOperation->extracts(['nPiece', 'numberMin', 'numberMax', 'validatedFrom', 'validatedTo']) + ['imports' => $imports] + $ruling + $validatedTrace;

	}

	/**
	 * Les lignes d'un cahier vidé, son solde initial et ses brouillons, se suppriment avant de s'effacer :
	 * chacune signée à sa création, son effacement s'inscrit dans la chaîne des signatures, comme une
	 * suppression depuis le cahier (`CashLib::markAsDeleted()`). La signature s'écrit dans la transaction
	 * du geste (`SignatureLib::sign()`), avant l'effacement de la ligne, que les cahiers soient vidés un à
	 * un (`resetCash()`) ou avec tout le paquet.
	 */
	private static function markCashAsDeleted(\Collection $cRegisterEmptied): void {

		if($cRegisterEmptied->empty()) {
			return;
		}

		$cCash = \cash\Cash::model()
			->select(\cash\Cash::getSelection())
			->whereRegister('IN', $cRegisterEmptied)
			->whereStatus('!=', \cash\Cash::DELETED)
			->option('for-update')
			->getCollection();

		if($cCash->empty()) {
			return;
		}

		// Écriture de masse en tableau : chaque ligne signe ensuite elle-même son effacement, avec ce qu'elle
		// portait et le statut posé ici
		\cash\Cash::model()
			->whereId('IN', $cCash)
			->update(['status' => \cash\Cash::DELETED]);

		foreach($cCash as $eCash) {

			$eCash['status'] = \cash\Cash::DELETED;

			\cash\CashLib::signDeleted($eCash);

		}

	}

	/**
	 * Les cahiers vidés quand d'autres sont gardés, avec leurs lignes supprimées, leurs transactions et leurs
	 * imports. Une écriture par table, comme le reste du geste.
	 */
	private static function resetCash(\Collection $cRegisterEmptied): void {

		if($cRegisterEmptied->empty()) {
			return;
		}

		$ids = $cRegisterEmptied->getIds();

		// Un cahier vidé n'a plus que des lignes supprimées (`markCashAsDeleted()`), dont la dernière signature,
		// celle de leur effacement, reste dans `securing\Signature`
		\cash\Cash::model()
			->whereRegister('IN', $ids)
			->delete();

		\cash\Transaction::model()
			->whereRegister('IN', $ids)
			->delete();

		\cash\Import::model()
			->whereRegister('IN', $ids)
			->delete();

		// Par son Lib, qui vide la mémoire des modes reçus : un mode rendu redevient libre dans le même processus
		\cash\RegisterMethodLib::deleteByRegisters($ids);

		\cash\Register::model()
			->whereId('IN', $ids)
			->delete();

	}

	/**
	 * Par cahier désactivé gardé, les opérations validées déjà en comptabilité, que le geste en sort
	 * (`unlinkCashKept()`) et qu'aucun import ne reprendra (`CashLib::whereForAccounting()`) : leur nombre, la
	 * somme des encaissements et celle des sorties, lus avant que le geste efface leur empreinte.
	 *
	 * @return list<array{register: int, nCash: int, credit: float, debit: float}>
	 */
	private static function getCashInactiveTrace(\Collection $cRegisterKept): array {

		$cRegisterInactive = $cRegisterKept->find(fn($eRegister) => $eRegister['status'] === \cash\Register::INACTIVE);

		if($cRegisterInactive->empty()) {
			return [];
		}

		$cCash = \cash\Cash::model()
			->select([
				'register',
				'nCash' => new \Sql('COUNT(*)', 'int'),
				'credit' => new \Sql('SUM(IF(type = '.\cash\Cash::model()->format(\cash\Cash::CREDIT).', amountIncludingVat, 0))', 'float'),
				'debit' => new \Sql('SUM(IF(type = '.\cash\Cash::model()->format(\cash\Cash::DEBIT).', amountIncludingVat, 0))', 'float'),
			])
			->whereRegister('IN', $cRegisterInactive)
			->whereStatus(\cash\Cash::VALID)
			->whereSource('!=', \cash\Cash::INITIAL)
			->whereAccountingHash('!=', NULL)
			->option('for-update')
			->group('register')
			->sort(['register' => SORT_ASC])
			->getCollection();

		$trace = [];

		foreach($cCash as $eCash) {
			$trace[] = [
				'register' => $eCash['register']['id'],
				'nCash' => $eCash['nCash'],
				'credit' => round($eCash['credit'], 2),
				'debit' => round($eCash['debit'], 2),
			];
		}

		return $trace;

	}

	/**
	 * Ce que les cahiers gardés tenaient de la comptabilité effacée : le passage en comptabilité de leurs
	 * lignes, et l'opération bancaire de leurs lignes et de leurs versements. Le reste ne change pas, ni les
	 * montants, ni la source, ni le lien aux ventes et aux règlements.
	 */
	private static function unlinkCashKept(\Collection $cRegisterKept): void {

		$ids = $cRegisterKept->getIds();

		// Écritures de masse en tableau : ni le passage en comptabilité d'une ligne, ni l'opération bancaire
		// d'un versement ne sont signés
		\cash\Cash::model()
			->whereRegister('IN', $ids)
			->whereAccountingHash('!=', NULL)
			->update(['accountingHash' => NULL]);

		// Un versement qu'une ligne de caisse solde redevient soldé à la main (`TransactionLib::applyManualPayout()`).
		// Celui qu'aucune ligne ne porte attend de nouveau son opération bancaire : rapproché sans elle, il ne se
		// rapprocherait plus jamais (`Transaction::acceptReconciliateCashflow()`)
		$mCash = \cash\Cash::model()
			->whereTransaction(new \Sql('m1.id'))
			->whereStatus('!=', \cash\Cash::DELETED);

		\cash\Transaction::model()
			->whereRegister('IN', $ids)
			->whereCashflow('!=', NULL)
			->where($mCash->existsSql())
			->update(['cashflow' => NULL]);

		\cash\Transaction::model()
			->whereRegister('IN', $ids)
			->whereCashflow('!=', NULL)
			->update([
				'cashflow' => NULL,
				'status' => \cash\Transaction::WAITING,
			]);

		// Une ligne supprimée aussi : la trace de son effacement porte son opération bancaire
		$cCash = \cash\Cash::model()
			->select(\cash\Cash::getSelection())
			->whereRegister('IN', $ids)
			->whereCashflow('!=', NULL)
			->option('for-update')
			->getCollection();

		foreach($cCash as $eCash) {
			\cash\CashLib::detachCashflow($eCash);
		}

	}

	/**
	 * Les règlements que la caisse effacée tenait : ce qui les relie à un cahier vidé. Sans cahier gardé,
	 * ce sont tous les règlements de la structure qui touchent la caisse, y compris ceux qu'elle a écartés.
	 *
	 * Un cahier vidé n'a plus que des lignes supprimées (`markCashAsDeleted()`), que le geste efface. Le lien à la ligne
	 * part avec le lien au cahier et le statut, que le produit écrit toujours ensemble (`CashLib::restoreLinked()`) :
	 * aucune clé étrangère ne tient le règlement à la ligne, d'une base à l'autre. Un règlement que sa ligne
	 * verrouillait s'ouvre de nouveau, comme quand la ligne est supprimée depuis le cahier (`PaymentLib::unlock()`),
	 * et un règlement clos le reste. Celui d'une ligne d'un cahier gardé reste lié et verrouillé.
	 *
	 * Ces écritures se font en masse sur la base commune, et non par `PaymentLib` règlement par règlement :
	 * `PaymentLib::unlock()` écrit une ligne, et le geste détache tout ce que tenaient les cahiers vidés, en
	 * une requête là où une boucle lirait les règlements puis en écrirait autant.
	 */
	private static function unlinkCash(\structure\Structure $eStructure, \Collection $cRegisterKept, \Collection $cRegisterEmptied): void {

		if($cRegisterKept->empty()) {

			\payment\Payment::model()
				->whereStructure($eStructure)
				->whereCash('!=', NULL)
				->whereClosed(FALSE)
				->update(['locked' => FALSE]);

			$cPayment = \selling\HistoryLib::getPaymentsWithInvoice(\payment\Payment::model()
				->whereStructure($eStructure)
				->whereCash('!=', NULL));

			\payment\Payment::model()
				->whereStructure($eStructure)
				->or(
					fn() => $this->whereRegister('!=', NULL),
					fn() => $this->whereCashStatus('!=', \payment\Payment::WAITING),
				)
				->update([
					'cash' => NULL,
					'register' => NULL,
					'cashStatus' => \payment\Payment::WAITING,
				]);

			\selling\HistoryLib::createByPayments($cPayment, 'invoice-cash-unreconciled');

			return;

		}

		// Les identifiants sont lus dans la base de la structure et posés dans la base commune, sans
		// jointure entre les deux. Le détachement se fait par le cahier : le lien au cahier et le lien à
		// la ligne pointent d'une base à l'autre, sans clé étrangère qui les tienne ensemble. Un règlement
		// écarté sans cahier garde son statut : il dit un choix sur la caisse, qui reste
		if($cRegisterEmptied->empty()) {
			return;
		}

		\payment\Payment::model()
			->whereStructure($eStructure)
			->whereRegister('IN', $cRegisterEmptied->getIds())
			->whereCash('!=', NULL)
			->whereClosed(FALSE)
			->update(['locked' => FALSE]);

		$cPayment = \selling\HistoryLib::getPaymentsWithInvoice(\payment\Payment::model()
			->whereStructure($eStructure)
			->whereRegister('IN', $cRegisterEmptied->getIds())
			->whereCash('!=', NULL));

		\payment\Payment::model()
			->whereStructure($eStructure)
			->whereRegister('IN', $cRegisterEmptied->getIds())
			->update([
				'cash' => NULL,
				'register' => NULL,
				'cashStatus' => \payment\Payment::WAITING,
			]);

		\selling\HistoryLib::createByPayments($cPayment, 'invoice-cash-unreconciled');

	}

	/**
	 * Les liens que la base commune garde vers les écritures et les opérations bancaires effacées, et ce
	 * qui marquait les documents passés en comptabilité ou écartés de la comptabilité. `$cPaymentExternal` porte
	 * les règlements que l'import d'une ligne du cahier ou d'une cagnotte a dits intégrés sans leur poser
	 * d'empreinte (`preaccounting\ImportLib::getPaymentsByExternal()`), dont la facture reçoit aussi la ligne de
	 * retrait.
	 */
	private static function unlinkCommon(\structure\Structure $eStructure, \Collection $cPaymentExternal): void {

		// L'historique des factures dit ce que le geste leur retire, lu avant les écritures de masse : leur
		// rapprochement bancaire, le passage de leurs règlements et le leur en comptabilité
		$cPaymentReconciled = \selling\HistoryLib::getPaymentsWithInvoice(\payment\Payment::model()
			->whereStructure($eStructure)
			->whereCashflow('!=', NULL));

		$cPaymentAccounted = \payment\PaymentAccountingLib::withExternal(\selling\HistoryLib::getPaymentsWithInvoice(\payment\Payment::model()
			->whereStructure($eStructure)
			->whereAccountingHash('!=', NULL)), $cPaymentExternal);

		$cInvoiceAccounted = \selling\Invoice::model()
			->select(['id', 'structure'])
			->whereStructure($eStructure)
			->whereAccountingHash('!=', NULL)
			->getCollection();

		\payment\Payment::model()
			->whereStructure($eStructure)
			->or(
				fn() => $this->whereCashflow('!=', NULL),
				fn() => $this->whereAccountingHash('!=', NULL),
				fn() => $this->whereAccountingDifference('!=', NULL),
				fn() => $this->whereAccountingIgnoredAt('!=', NULL),
			)
			->update([
				'cashflow' => NULL,
				'accountingHash' => NULL,
				'accountingDifference' => NULL,
				'accountingIgnoredAt' => NULL,
			]);

		\payment\Wallet::model()
			->whereStructure($eStructure)
			->or(
				fn() => $this->whereCashflow('!=', NULL),
				fn() => $this->whereAccountingHash('!=', NULL),
			)
			->update([
				'cashflow' => NULL,
				'accountingHash' => NULL,
			]);

		\selling\Sale::model()
			->whereStructure($eStructure)
			->or(
				fn() => $this->whereAccountingHash('!=', NULL),
				fn() => $this->whereAccountingIgnoredAt('!=', NULL),
			)
			->update([
				'accountingHash' => NULL,
				'accountingIgnoredAt' => NULL,
			]);

		\selling\Invoice::model()
			->whereStructure($eStructure)
			->whereAccountingHash('!=', NULL)
			->update(['accountingHash' => NULL]);

		\selling\HistoryLib::createByPayments($cPaymentReconciled, 'invoice-bank-unreconciled');
		\selling\HistoryLib::createByPayments($cPaymentAccounted, 'invoice-payment-unaccounted');

		foreach($cInvoiceAccounted as $eInvoice) {
			\selling\HistoryLib::createByElement($eInvoice, 'invoice-unaccounted');
		}

		\structure\MemberLib::deleteViewCached($eStructure, 'viewAccountingYear');
		\structure\MemberLib::deleteViewCached($eStructure, 'viewAccountingBankAccount');

	}

	/**
	 * Les numéros de compte que la structure retrouvera : le plan générique de son dernier exercice, d'où
	 * repart le premier exercice qu'elle ouvrira (`AccountLib::duplicateForFinancialYear()`), et les comptes
	 * des cahiers gardés, qu'il recrée (`RegisterLib::getAccountsRecreated()`). Le dernier exercice et non
	 * l'exercice ouvert du jour : une structure aux exercices clos ou à venir tient un plan que celui du
	 * jour ne dirait pas.
	 */
	private static function getClassesKept(\Collection $cFinancialYear, \Collection $cRegisterKept): array {

		$plan = \company\CompanySetting::DEFAULT_PLAN;
		$startDate = NULL;

		foreach($cFinancialYear as $eFinancialYear) {

			if($startDate === NULL or $eFinancialYear['startDate'] > $startDate) {
				$plan = $eFinancialYear['plan'];
				$startDate = $eFinancialYear['startDate'];
			}

		}

		$classes = GenericAccountLib::deferred($plan)->getColumn('class');

		foreach($cRegisterKept as $eRegister) {
			$classes = array_merge($classes, array_filter(
				[$eRegister['accountNumber'], $eRegister['bankAccountNumber'], $eRegister['feeAccountNumber']],
				fn($class) => $class !== NULL
			));
		}

		return array_values(array_unique($classes));

	}

	/**
	 * Les numéros de compte que `$classesKept` ne contient pas, retirés des fiches qui les citent : une
	 * fiche qui n'a plus de compte revient parmi les comptes manquants, au lieu de citer un numéro qui ne
	 * mène plus nulle part. Les numéros par profil ne vivent que dans les réglages gardés, et les lignes de
	 * caisse que dans les cahiers gardés, les cahiers vidés étant déjà effacés (`resetCash()`).
	 *
	 * @return int Le nombre de comptes choisis par nature effacés, les seuls à perdre leur ligne.
	 */
	private static function removeAccountNumbers(\structure\Structure $eStructure, array $classesKept, bool $keepConfiguration): int {

		\product\ProductLib::removeAccountNumbers($eStructure, $classesKept);
		\selling\ItemLib::removeAccountNumbers($eStructure, $classesKept);
		\selling\CustomerLib::removeAccountNumbers($eStructure, $classesKept);
		\selling\ConfigurationLib::removeAccountNumbers($eStructure, $classesKept);
		\payment\WalletLib::removeAccountNumbers($eStructure, $classesKept);

		\thirdParty\ThirdPartyLib::removeAccountNumbers($classesKept);
		\invoicing\LineLib::removeAccountNumbers($classesKept);
		\cash\CashLib::removeAccountNumbers($classesKept);

		if($keepConfiguration) {
			\account\ConfigurationLib::removeAccountNumbers($classesKept);
		}

		return NatureAccountLib::removeAccountNumbers($eStructure, $classesKept);

	}

	/**
	 * Les modules de l'aide comptable que `deleteHelp()` efface, à tenir avec ses appels.
	 */
	public static function getHelpModulesEmptied(): array {

		return [
			\help\File::class,
			\help\Message::class,
			\help\Year::class,
		];

	}

	/**
	 * Les demandes d'aide traitées et ce qu'elles portent en base de la structure, des parents vers les
	 * tables filles, chaque table filtrée par les identifiants que son parent vient d'effacer. Une ligne
	 * qui cite une demande absente s'efface aussi. Les modules effacés sont ceux de
	 * `getHelpModulesEmptied()`, que `ResetModuleSentinel` compare aux modules de `help`.
	 *
	 * @return int Le nombre de demandes effacées.
	 */
	private static function deleteHelp(\structure\Structure $eStructure): int {

		$nAccountingHelp = AccountingHelp::model()
			->whereStructure($eStructure)
			->whereStatus('!=', AccountingHelp::WAITING)
			->option('for-update')
			->count();

		$accountingHelpKept = AccountingHelpLib::deleteForReset($eStructure);

		\help\FileLib::deleteForReset($accountingHelpKept);
		\help\MessageLib::deleteForReset($accountingHelpKept);
		\help\YearLib::deleteForReset($accountingHelpKept);

		return $nAccountingHelp;

	}

	/**
	 * Les tâches en attente ou perdues qui servaient la comptabilité effacée.
	 */
	private static function deleteTasks(\structure\Structure $eStructure): int {

		$nTask = 0;

		foreach(self::getTaskActions() as $action) {
			$nTask += \queue\TaskLib::deleteByReference($eStructure['id'], $action);
		}

		return $nTask;

	}

	/**
	 * L'archive d'un exercice, générée sans être enregistrée, dans un fichier temporaire que l'appelant
	 * retire après l'envoi : la réinitialisation efface la table des archives, et un exercice remis à
	 * zéro n'en garde aucune.
	 */
	public static function buildArchive(\financialYear\FinancialYear $eFinancialYear): string {

		$eArchive = new \financialYear\Archive([
			'financialYear' => $eFinancialYear,
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
		]);

		// tempnam() crée le fichier qu'il nomme, et PharData n'écrit qu'un nom en .zip : l'archive prend
		// un nom voisin. L'extension zip n'est pas installée partout, Phar l'est avec PHP
		// (précédent : proof/lib/Export.l.php).
		$base = tempnam(sys_get_temp_dir(), 'reset');
		unlink($base);

		$file = $base.'.zip';

		$archive = new \PharData($file);
		$archive->startBuffering();

		foreach(\financialYear\ArchiveSetting::DOCUMENT_TYPES as $type) {

			if($eFinancialYear->acceptArchive($type) === FALSE) {
				continue;
			}

			$eArchiveDocument = new \financialYear\ArchiveDocument([
				'type' => $type,
				'archive' => $eArchive,
			]);

			$archive->addFromString('archive-'.$type.'.csv', \financialYear\ArchiveDocumentLib::generate($eArchiveDocument));

		}

		$archive->stopBuffering();

		unset($archive);

		return $file;

	}

}
?>
