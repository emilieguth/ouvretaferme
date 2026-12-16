<?php
namespace cash;

class Register extends RegisterElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'openedSince' => new \Sql('closedAt + INTERVAL 1 DAY'),
			'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
			'bankAccount?' => fn($e) => \account\Account::delegate($e, 'bankAccountNumber'),
			'feeAccount?' => fn($e) => \account\Account::delegate($e, 'feeAccountNumber'),
			'paymentMethod' => fn($e) => \payment\MethodLib::ask($e['paymentMethod'], \structure\Structure::getConnected()),
			'pending?' => fn($e) => fn($key) => RegisterLib::countPending($e)[$key],
			'validated?' => fn($e) => fn() => RegisterLib::hasValidated($e),
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Les lignes du cahier portent-elles leur numéro de compte à cette date ? Au livre des recettes,
	 * l'import prend celui que le plan donne à leur nature (`Cash::getAccountingImportAccount()`), et
	 * seul le compte du cahier reste le sien. `hasAccounts` est la préférence enregistrée, que le livre
	 * des recettes suspend pour les lignes sans l'effacer : au passage au réel, elles retrouvent leurs
	 * numéros. `RegisterLib::acceptAccounts()` dit autre chose, si le formulaire du cahier les montre.
	 */
	public function usesAccounts(string $date): bool {

		$this->expects(['hasAccounts']);

		return (
			$this['hasAccounts'] and
			\financialYear\FinancialYearLib::getFinancialYearForDateOrLast($date)->isCashReceipts() === FALSE
		);

	}

	/**
	 * Une ligne importée dans une période close est reportée au lendemain de la clôture : le mouvement a bien eu lieu,
	 * et refuser de l'écrire ferait dériver le cahier de son compte.
	 */
	public function getImportDate(string $date): string {

		$this->expects(['closedAt']);

		if($this['closedAt'] !== NULL and $date <= $this['closedAt']) {
			return $this->getFirstOpenDate();
		}

		return $date;

	}

	/**
	 * Le premier jour où une opération peut encore s'écrire : le lendemain de la clôture, celle-ci
	 * couvrant tout le jour qu'elle porte (`isClosedByDate()`).
	 */
	public function getFirstOpenDate(): ?string {

		$this->expects(['closedAt']);

		if($this['closedAt'] === NULL) {
			return NULL;
		}

		return date('Y-m-d', strtotime($this['closedAt'].' + 1 day'));

	}

	/**
	 * Un cahier en paiement en ligne a vocation à être alimenté par les transactions Stripe.
	 * Tant qu'il n'est pas relié, il reste alimenté à la main : on se contente de proposer l'import.
	 */
	public function requireStripe(): bool {

		$this->expects(['paymentMethod' => ['fqn']]);

		return ($this['paymentMethod']['fqn'] === \payment\MethodLib::ONLINE_CARD);

	}

	/**
	 * Un solde passé sous zéro refuse la clôture, sauf sur un cahier relié à Stripe. Une caisse ne
	 * peut pas sortir plus qu'elle ne contient, donc son négatif signale une saisie manquante ou
	 * fausse. Le solde Stripe, lui, devient réellement négatif quand une commission reste due après
	 * un remboursement, jusqu'à ce que Stripe la reprenne sur le versement suivant. Un cahier carte
	 * tenu à la main garde le refus : sans le compte, rien ne dit que son négatif est celui de Stripe.
	 * Un cahier relié tenu sur un compte de caisse le garde aussi quand la période de `$date` est en
	 * comptabilité complète (`isCashAccountRefused()`).
	 */
	public function isBalanceNegativeBlocking(string $date): bool {

		return (($this->requireStripe() and $this->isStripeLinked() and $this->isCashAccountRefused($date) === FALSE) === FALSE);

	}

	/**
	 * Le PCG veut le solde du 53 débiteur ou nul (art. 1215-53), donc un cahier relié à Stripe, dont le
	 * solde peut passer sous zéro, n'y tient pas ses écritures. Le livre des recettes n'est pas régi par le
	 * PCG : un cahier relié s'y clôture sous zéro sur un 53 comme sur un 517, et s'y relie.
	 *
	 * Le régime est celui de l'exercice où s'écrit ce qui entre au cahier à `$date` (la date de clôture,
	 * celle de l'opération validée, de la liaison ou de la reprise), pas celui d'aujourd'hui : une
	 * structure qui passe au livre des recettes clôture encore la fin de son exercice au réel. La seule
	 * date en jeu est lue (arbitrage du 22/11) : une clôture ou une validation à une date du livre des
	 * recettes valide aussi, sous zéro, les opérations antérieures d'un exercice au réel resté ouvert.
	 * Une structure sans aucun exercice ne tient pas de comptabilité et rien n'est refusé ; une date
	 * sans exercice lit le dernier, comme le reste du cahier (arbitrage du 23/11).
	 */
	public function isCashAccountRefused(string $date): bool {

		$this->expects(['accountNumber']);

		return (
			self::isCashAccountNumber($this['accountNumber']) and
			\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasFinancialYears'] and
			RegisterLib::isCashReceiptsByDate($this, $date) === FALSE
		);

	}

	/**
	 * La liaison d'un cahier Stripe à `$date` : relié, son solde suit celui du compte et peut passer sous zéro, ce que
	 * le PCG refuse au compte de caisse dans un exercice en comptabilité complète. Un cahier SumUp n'y est pas soumis :
	 * son solde à recevoir ne descend pas sous zéro.
	 */
	public function isCashAccountRefusedOnLink(string $date): bool {

		return (
			$this->requireStripe() and
			$this->isCashAccountRefused($date)
		);

	}

	/**
	 * Un cahier Stripe, relié ou à relier, tenu sur un 53 alors que la structure a encore un exercice ouvert en
	 * comptabilité complète : une clôture, une validation ou une liaison dans cet exercice le refuse. Son compte doit
	 * pouvoir passer en 517, au livre des recettes compris (`RegisterLib::acceptAccounts()`). La fenêtre ne lit pas de
	 * date (arbitrage du 23/11) : elle couvre le cahier jamais ouvert, celui dont la période commence avant le premier
	 * exercice, et l'aller-retour entre les deux régimes.
	 */
	public function isCashAccountToChange(): bool {

		// Un cahier neuf n'a pas de compte à quitter
		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['accountNumber']);

		return (
			$this->requireStripe() and
			$this->isCashAccountRefusedByOpenExercise($this['accountNumber'])
		);

	}

	/** La règle de `isCashAccountToChange()` sur un numéro qui n'est pas encore celui du cahier. */
	private function isCashAccountRefusedByOpenExercise(?string $accountNumber): bool {

		return (
			self::isCashAccountNumber($accountNumber) and
			RegisterLib::hasOpenFullAccounting()
		);

	}

	/**
	 * Les numéros d'un cahier se construisent avec `hasAccounts`, sauf à la modification au livre des recettes, où
	 * le cahier ne les montre que pour quitter le 53 et garde ses comptes (`RegisterLib::getPropertiesUpdate()`) :
	 * renoncer aux comptes l'en ferait sortir vers une classe que `stripeCash` ne contrôle pas.
	 */
	private function keepAccounts(): void {

		if($this->exists() === FALSE or RegisterLib::isCashReceipts() === FALSE) {
			throw new \UnsupportedException();
		}

		$this->expects(['hasAccounts']);

		// Lu par `held`, `used` et `stripeCash` : le cahier garde ses comptes, il ne les reprend pas
		$this['accountsResumed'] = FALSE;

	}

	/**
	 * Le cahier Stripe quitte-t-il son compte de caisse en prenant `$accountNumber` ? Sa part sur ce compte au grand
	 * livre le suit alors sur le nouveau (décision du 23/11, `RegisterLib::update()`), qu'elle soit positive ou négative.
	 * Les numéros se comparent complétés, comme le formulaire, qui poste le compte à chaque enregistrement.
	 */
	public function isCashAccountLeft(?string $accountNumber): bool {

		return (
			$accountNumber !== NULL and
			$this->isStripeOnCashAccount() and
			\account\AccountLabelLib::pad($accountNumber) !== \account\AccountLabelLib::pad($this['accountNumber'])
		);

	}

	/** Un cahier Stripe enregistré, relié ou à relier, qui tient ses écritures sur un compte de caisse. */
	public function isStripeOnCashAccount(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['accountNumber']);

		return ($this->requireStripe() and self::isCashAccountNumber($this['accountNumber']));

	}

	/** L'écran propose-t-il de reporter aussi le solde initial (`RegisterLib::getCashAccountTransfers()`, préparé par la page) ? */
	public function hasInitialTransfer(): bool {

		if(
			$this->exists() === FALSE or
			$this->canUpdate() === FALSE
		) {
			return FALSE;
		}

		$this->expects(['cashAccountTransfers']);

		return array_any($this['cashAccountTransfers'], fn(array $transfer) => $transfer['initial'] !== 0.0);

	}

	/** Le message dit ce que l'enregistrement a écrit du solde initial, qu'il recalcule sans suivre la case cochée. */
	public function getUpdatedKey(): string {

		return match($this['isInitialTransferred']) {
			TRUE => 'Register::updatedInitial',
			FALSE => 'Register::updatedInitialKept',
			NULL => 'Register::updated',
		};

	}

	public static function isCashAccountNumber(?string $accountNumber): bool {

		return (
			$accountNumber !== NULL and
			\account\AccountLabelLib::isFromClass($accountNumber, \account\AccountSetting::CASH_ACCOUNT_CLASS)
		);

	}

	/**
	 * Un seul cahier Stripe actif à la fois, comme à la création (`RegisterLib::getPaymentMethods()`) :
	 * un second recevrait les mêmes transactions que le premier.
	 */
	public function isStripeTaken(): bool {

		$this->expects(['id']);

		return (
			$this->requireStripe() and
			Register::model()
				->wherePaymentMethod($this['paymentMethod'])
				->whereStatus(Register::ACTIVE)
				->whereId('!=', $this['id'])
				->exists()
		);

	}

	/**
	 * Le compte des règlements pris s'accepte en argument parce que l'écran du cahier l'a déjà payé pour dire la
	 * raison du refus (`page/index.p.php`) ; sans lui, la méthode le relit (`RegisterLib::countPaymentsTaken()`).
	 * `NULL` y dit « je ne te le donne pas », et non « aucun règlement pris ».
	 */
	public function acceptReactivate(?int $paymentsTaken = NULL): bool {

		return (
			$this['status'] === Register::INACTIVE and
			$this->isStripeTaken() === FALSE and
			RegisterMethodLib::getReceiver($this['paymentMethod'])->empty() and
			($paymentsTaken ?? RegisterLib::countPaymentsTaken($this)) === 0
		);

	}

	/**
	 * Un cahier Stripe non relié n'accepte plus rien : sans son compte, il ne verrait jamais les
	 * frais prélevés sur chaque transaction et dériverait du solde réel. Seuls les 8 cahiers
	 * antérieurs à la fonctionnalité, et un cahier dont le compte vient d'être révoqué, peuvent
	 * s'y trouver — la création d'un cahier Stripe exige désormais un compte OAuth.
	 */
	public function isStripeUnlinked(): bool {

		return ($this->requireStripe() and $this->isStripeLinked() === FALSE);

	}

	public function isStripeLinked(): bool {

		$this->expects(['stripe']);

		return ($this['stripe'] !== NULL);

	}

	public function isSumupLinked(): bool {

		$this->expects(['sumup']);

		return ($this['sumup'] !== NULL);

	}

	public function isLinked(): bool {

		return ($this->isStripeLinked() or $this->isSumupLinked());

	}

	/**
	 * Un cahier SumUp n'est alimenté par son compte qu'une fois relié : tenu à la main sur ce mode, il
	 * reste libre (arbitrage du 14/09), là où le cahier Stripe est verrouillé par son mode seul.
	 */
	public function isFedByPartner(): bool {

		return ($this->requireStripe() or $this->isLinked());

	}

	/**
	 * Un cahier carte tenu à la main reçoit les remises de la banque nettes de leur commission : c'est à lui que
	 * revient la ligne de frais d'une remise (`SuggestionLib::import()`). Un cahier relié tient les siens de son
	 * partenaire.
	 */
	public function acceptCardFee(): bool {

		$this->expects(['paymentMethod' => ['fqn']]);

		return (
			$this['paymentMethod']['fqn'] === \payment\MethodLib::CARD and
			$this->isFedByPartner() === FALSE
		);

	}

	/**
	 * Seul un cahier « Carte bancaire » tenu à la main reçoit les règlements d'autres modes (décidé le 2026-12-08) :
	 * une structure qui encaisse la carte sous un mode qu'elle a créé, comme « Carte bancaire par Square », les verse
	 * dans le cahier qui porte déjà le compte, les frais et le refus des apports de la carte. Un cahier relié tient
	 * ses lignes des transactions de son partenaire, jamais d'un mode, et aucun cahier « Carte bancaire » ne se relie.
	 */
	public function acceptPaymentMethodsReceived(): bool {

		$this->expects(['status', 'paymentMethod' => ['fqn']]);

		return (
			$this['status'] === Register::ACTIVE and
			$this['paymentMethod']['fqn'] === \payment\MethodLib::CARD and
			$this->isLinked() === FALSE
		);

	}

	/**
	 * Le compte d'une ligne de frais du cahier : celui choisi sur le cahier, à défaut la classe de la tenue.
	 * La tenue se lit à la date de la ligne, un import pouvant remonter sur un exercice antérieur, et à
	 * défaut d'exercice à cette date sur le dernier, celui que la ligne rejoindra.
	 */
	public function getFeeAccountNumber(string $date): ?string {

		$this->expects(['hasAccounts', 'feeAccountNumber']);

		if($this['hasAccounts'] === FALSE) {
			return NULL;
		}

		return $this['feeAccountNumber'] ?? (string)CashSetting::getFeeAccountClass(\financialYear\FinancialYearLib::getFinancialYearForDateOrLast($date)->isCashReceipts());

	}

	public function getPartner(): ?string {

		if($this->isStripeLinked()) {
			return Import::STRIPE;
		} else if($this->isSumupLinked()) {
			return Import::SUMUP;
		} else {
			return NULL;
		}

	}

	/**
	 * Le message de la reprise au propre (`RepriseLib::get()`) ne s'affiche que sur un cahier Stripe : son solde à
	 * une date passée se lit chez Stripe, quand celui de SumUp se reconstitue depuis ses transactions, et un cahier
	 * SumUp tenu en ventes groupées par jour franchit le seuil sans que son solde soit faux (décision du 30/10/2026).
	 * Seul le message est concerné : la reprise d'un import SumUp borne toujours les suggestions du cahier carte.
	 */
	public function acceptRepriseProposal(): bool {

		return $this->isStripeLinked();

	}

	public function isCardFallback(\payment\Payment $ePayment): bool {

		$this->expects(['paymentMethod', 'stripe', 'sumup']);

		return (
			$this->getPartner() === Import::SUMUP and
			$ePayment['method']->is($this['paymentMethod']) === FALSE
		);

	}

	public function acceptOperation(string $source, string $type, Transaction $eTransaction = new Transaction()): bool {

		$this->expects([
			'paymentMethod' => ['fqn'],
			'stripe',
			'sumup'
		]);

		// Relié, toutes ses opérations viennent de son compte ; Stripe non relié, il est suspendu. Dans
		// les deux cas, aucune saisie libre : seule une écriture qui solde une transaction sans
		// document à rapprocher peut y entrer, et son sens comme sa nature lui sont imposés.
		if($this->isFedByPartner()) {

			// Une exception, et une seule : un écart avec le compte que plus aucun geste du produit ne
			// peut expliquer. Il refuse la clôture (`RegisterLib::hasStripeGap()`), et le cahier serait
			// enfermé sans une issue. Elle emprunte la saisie manuelle ordinaire, qui porte déjà le
			// compte, la TVA et le libellé. La propriété est posée par la page depuis
			// `RegisterLib::getRegularization()` ; absente, elle vaut refus, ce qui est le bon défaut.
			if($source === Cash::OTHER and ($this['stripeRegularization'] ?? NULL) !== NULL) {
				return TRUE;
			}

			return (
				$eTransaction->notEmpty() and
				$eTransaction->acceptCreateCash() and
				$source === $eTransaction->getCashSource() and
				$type === $eTransaction->getCashType()
			);

		}

		if($source === Cash::PRIVATE) {
			return (
				in_array($this['paymentMethod']['fqn'], \payment\MethodLib::CARDS) === FALSE and
				in_array($this['paymentMethod']['fqn'], \payment\MethodLib::BANK) === FALSE and
				in_array($this['paymentMethod']['fqn'], [\payment\MethodLib::WALLET]) === FALSE
			);
		}

		if($source === Cash::BANK_MANUAL and $type === Cash::CREDIT) {
			return ($this['paymentMethod']['fqn'] === \payment\MethodLib::CASH);
		}

		if($source === Cash::BUY_MANUAL) {
			return ($this['paymentMethod']['fqn'] !== \payment\MethodLib::CHECK);
		}

		// La correction du solde initial a son propre geste, qui calcule son sens et son montant (`cash:doUpdateInitial`),
		// et l'écart de caisse le sien, réservé aux espèces (`cash:doUpdateBalance`) : la saisie libre ne les écrit pas
		if($source === Cash::BALANCE) {
			return $this->acceptUpdateBalance();
		}

		return in_array($source, [Cash::SELL_SALE, Cash::INITIAL_CORRECTION]) === FALSE;

	}

	public function acceptCash(): bool {

		return ($this['status'] === Register::ACTIVE and $this['closedAt'] < \Clock::date());

	}

	/**
	 * `$suggestions` compte les lignes que le panneau d'import montre, borné ou non.
	 */
	public function acceptSuggestionsMass(int $suggestions): bool {
		return ($suggestions >= CashSetting::SUGGESTIONS_MASS_MIN);
	}

	public function acceptTodo(): bool {
		return ($this['status'] === Register::ACTIVE);
	}

	public function assertTodo(): bool {
		return $this->acceptTodo() and $this->canWrite();
	}

	/**
	 * Un cahier n'existe vraiment qu'une fois son solde initial posé : c'est lui qui fixe le point
	 * de départ du solde et la date avant laquelle rien ne peut entrer. Tant qu'il manque, le cahier
	 * n'a ni `closedAt` ni première position, et tout ce qu'on y écrirait partirait de nulle part.
	 *
	 * `operations` compte toutes les écritures, solde initial compris : à zéro, il n'y a rien du tout.
	 */
	public function isInitialized(): bool {

		$this->expects(['operations']);

		return ($this['operations'] > 0);

	}

	/**
	 * Un cahier ne reçoit un import qu'une fois son solde initial posé : `CashLib::create()` refuse
	 * toute écriture avant lui, et rien de ce que l'import écrit ne peut en tenir lieu.
	 */
	public function acceptImport(): bool {

		return ($this->acceptCash() and $this->isInitialized());

	}

	public function acceptUpdateBalance(): bool {
		return (
			$this['status'] === Register::ACTIVE and
			$this['paymentMethod']['fqn'] === \payment\MethodLib::CASH
		);
	}

	/**
	 * La correction du solde initial, pour un solde de départ faux : un cahier relié tient son solde de son partenaire,
	 * et un cahier de `MethodLib::BANK` ou de cagnotte ne détient rien qu'on recompte : son solde est celui de la banque
	 * ou des cagnottes des clients (décidé le 2026-11-26). Au-delà de `CashSetting::INITIAL_CORRECTIONS_MAX`, le cahier
	 * n'en accepte plus. `$corrections` évite la requête quand l'appelant les a déjà comptées, sous verrou.
	 */
	public function acceptUpdateInitial(?int $corrections = NULL): bool {

		$this->expects(['status', 'paymentMethod' => ['fqn']]);

		return (
			$this['status'] === Register::ACTIVE and
			in_array($this['paymentMethod']['fqn'], \payment\MethodLib::BANK) === FALSE and
			$this['paymentMethod']['fqn'] !== \payment\MethodLib::WALLET and
			$this->isFedByPartner() === FALSE and
			$this->isInitialized() and
			($corrections ?? CashLib::countInitialCorrections($this)) < CashSetting::INITIAL_CORRECTIONS_MAX
		);

	}

	public function assertUpdateInitial(): bool {
		return ($this->acceptUpdateInitial() and $this->canWrite());
	}

	public function acceptClose(): bool {
		return ($this['status'] === Register::ACTIVE);
	}

	/**
	 * Ce cahier peut-il recevoir une régularisation d'écart ?
	 *
	 * Elle n'existe que pour un cahier Stripe : lui seul se compare à un compte, et lui seul refuse
	 * toute autre saisie. Un cahier tenu à la main constate son écart par `acceptUpdateBalance()`,
	 * en comptant ce qu'il a devant lui.
	 *
	 * Le compte doit encore être relié : sans lui, plus aucun solde n'est relevé, et il n'y a donc
	 * plus d'écart à constater. La question de savoir si la régularisation a lieu d'être à cet
	 * instant n'est pas ici mais dans `RegisterLib::getRegularization()` : elle demande un solde
	 * relevé et l'état des versements bancaires, que l'élément ne porte pas.
	 */
	public function acceptRegularize(): bool {

		return (
			$this->requireStripe() and
			$this->isStripeLinked() and
			$this->acceptCash()
		);

	}

	public function acceptRefresh(): bool {

		return $this->isLinked();

	}

	/**
	 * Actualiser un cahier, c'est importer depuis son partenaire, ce que l'offre ferme comme l'import quotidien
	 * (`ImportLib::acceptPartnerImport()`). Rapprocher les transactions déjà importées reste ouvert, par
	 * `acceptRefresh()` seul.
	 */
	public function acceptPartnerImport(): bool {

		return (
			$this->acceptRefresh() and
			ImportLib::acceptPartnerImport(\structure\Structure::getConnected())
		);

	}

	/**
	 * Le partenaire dont le mode du cahier lit le compte, NULL pour un mode tenu à la main. C'est le seul qu'une
	 * liaison peut poser : le partenaire posté n'est jamais que comparé à celui-ci.
	 */
	public function getPartnerByMethod(): ?string {

		$this->expects(['paymentMethod' => ['fqn']]);

		return match($this['paymentMethod']['fqn']) {
			\payment\MethodLib::ONLINE_CARD => Import::STRIPE,
			\payment\MethodLib::SUMUP_CARD => Import::SUMUP,
			default => NULL,
		};

	}

	/**
	 * Un cahier actif dont le mode lit le compte d'un partenaire déclaré, et qui n'y est pas relié. Sans déclaration,
	 * il n'a rien à lire et se tient à la main.
	 */
	public function isPartnerUnlinked(): bool {

		$this->expects([
			'status',
			'paymentMethod' => ['fqn'],
			'stripe',
			'sumup'
		]);

		$partner = $this->getPartnerByMethod();

		return (
			$this['status'] === Register::ACTIVE and
			$partner !== NULL and
			PartnerLib::getProvider($partner) !== NULL and
			$this->isLinked() === FALSE
		);

	}

	/**
	 * Le geste qui relie un cahier au compte de la structure chez le partenaire de son mode. Rendue à l'affichage, elle
	 * ne lève jamais : sans déclaration, elle rend FALSE.
	 */
	public function acceptLinkPartner(): bool {

		$this->expects(['id']);

		if(
			$this->isPartnerUnlinked() === FALSE or
			\structure\Structure::getConnected()->acceptRealService() === FALSE
		) {
			return FALSE;
		}

		return PartnerLib::acceptLink($this, $this->getPartnerByMethod());

	}

	/**
	 * Un cahier de caisse ne s'ouvre qu'à une structure qui est une entreprise, à l'écran comme sous
	 * une clé d'API, qui n'interroge que les accept*.
	 */
	public function acceptCreate(): bool {

		return \structure\Structure::getConnected()->isLegal();

	}

	/**
	 * Une ligne validée ne disparaît pas (CGI, art. 286, I, 3° bis ; BOI-TVA-DECLA-30-10-30, § 90) : un cahier qui en
	 * porte se clôture, il ne se supprime pas.
	 */
	public function acceptDelete(): bool {

		$this->expects(['operations', 'validated?']);

		return (
			$this['operations'] <= CashSetting::DELETE_LIMIT and
			$this['validated?']() === FALSE
		);

	}

	public function isClosedByDate(string $date): bool {

		$this->expects(['closedAt']);

		return ($date <= $this['closedAt']);

	}

	/**
	 * Le compte du cahier se contrôle quand le cahier le prend, à sa création ou quand il en change,
	 * et non à chaque enregistrement : un cahier écrit lui-même sur son compte, qui porte donc des
	 * écritures dès sa première opération. Un cahier qui reprend ses numéros prend son compte comme à sa
	 * création. Un cahier désactivé qui change de compte n'écrit plus : son compte se contrôle à sa
	 * réactivation.
	 */
	private function isAccountNumberTaken(?string $accountNumber): bool {

		if($this['hasAccounts'] === FALSE or $accountNumber === NULL) {
			return FALSE;
		}

		if($this->exists() === FALSE) {
			return TRUE;
		}

		$this->expects(['status']);

		return (
			$this['status'] === Register::ACTIVE and
			$this->isAccountNumberChanged($accountNumber)
		);

	}

	/**
	 * Le cahier prend-il ce compte, plutôt que de renvoyer le sien ? Le formulaire poste le compte à
	 * chaque enregistrement, et le numéro saisi peut omettre les zéros que le compte enregistré porte.
	 */
	private function isAccountNumberChanged(string $accountNumber): bool {

		if($this->exists() === FALSE) {
			return TRUE;
		}

		$this->expects(['accountNumber']);

		return (
			$this['accountsResumed'] or
			$this['accountNumber'] === NULL or
			\account\AccountLabelLib::pad($accountNumber) !== \account\AccountLabelLib::pad($this['accountNumber'])
		);

	}

	/**
	 * Un exercice où l'OD reporterait la part du cahier sur le 53 attend-il ses à-nouveaux ? Ils remettraient ensuite
	 * sur le 53 la part de l'exercice clos. L'exercice trouvé sert au lien du message.
	 */
	private function isOpeningBalanceWaited(): bool {

		$this['eFinancialYearWaiting'] = RegisterLib::getCashAccountFinancialYears()->find(
			fn(\financialYear\FinancialYear $eFinancialYear) => \financialYear\FinancialYearLib::isWaitingOpeningBalance($eFinancialYear),
			limit: 1,
			default: new \financialYear\FinancialYear()
		);

		return $this['eFinancialYearWaiting']->notEmpty();

	}

	/** Le cahier réactivé au livre des recettes quitte-t-il d'office son 53 (`RegisterLib::isAccountReplaced()`) ? */
	private function isCashAccountLeftByReactivation(string $status): bool {

		return (
			RegisterLib::isCashReceipts() and
			$status === Register::ACTIVE and
			$this['status'] === Register::INACTIVE and
			$this['hasAccounts'] and
			$this->isStripeOnCashAccount() and
			(
				RegisterLib::getActiveByAccountNumber($this['accountNumber'], $this)->notEmpty() or
				RegisterLib::isAccountNumberUsed($this['accountNumber'], $this)
			)
		);

	}

	/**
	 * Au livre des recettes, le cahier ne montre pas son compte, qui se remplace d'office à la réactivation
	 * (`RegisterLib::update()`) au lieu d'un refus qui demanderait d'en choisir un autre.
	 */
	private function isReactivated(string $status): bool {

		$this->expects(['status', 'hasAccounts', 'accountNumber']);

		return (
			RegisterLib::isCashReceipts() === FALSE and
			$status === Register::ACTIVE and
			$this['status'] === Register::INACTIVE and
			$this['hasAccounts'] and
			$this['accountNumber'] !== NULL
		);

	}

	/**
	 * Le compte que propose le refus. Un mode de règlement refusé ne dit pas quel compte proposer.
	 */
	private function getAccountProposed(\PropertyList $l): \account\Account {

		if($this->exists() === FALSE and $l->isBuilt('paymentMethod') === FALSE) {
			return new \account\Account();
		}

		return RegisterLib::getAccountProposed($this, $this['paymentMethod']);

	}

	public static function properties(\PropertyList $l): void {

		// Le mois arrive par l'adresse de la page, que n'importe quel lien peut forger
		$l->property('selectedMonth')
			->replaceCheck(fn(?string $month) => ($month !== NULL and \Filter::check('month', $month)));

		$l->property('status')
			->addAfterCheck('stripeTaken', fn(string $status) => ($status !== Register::ACTIVE or $this->isStripeTaken() === FALSE))
			// Revu sous verrou à l'écriture (`RegisterLib::update()`) : un règlement repris ailleurs ferait entrer l'encaissement deux fois
			->addAfterCheck('paymentTaken', fn(string $status) => ($status !== Register::ACTIVE or RegisterLib::countPaymentsTaken($this) === 0))
			->addAfterCheck('accountHeld', function(string $status) {

				if($this->isReactivated($status) === FALSE) {
					return TRUE;
				}

				$this['eRegisterHolder'] = RegisterLib::getActiveByAccountNumber($this['accountNumber'], $this);

				return $this['eRegisterHolder']->empty();

			})
			// Revu sous verrou à l'écriture (`RegisterLib::update()`) : le mode du cahier peut être reçu par un autre depuis
			// sa désactivation, et les deux cahiers prendraient les mêmes règlements
			->addAfterCheck('methodReceived', function(string $status) {

				if($status !== Register::ACTIVE or $this['status'] !== Register::INACTIVE) {
					return TRUE;
				}

				$this['eRegisterReceiver'] = RegisterMethodLib::getReceiver($this['paymentMethod']);

				return $this['eRegisterReceiver']->empty();

			})
			->addAfterCheck('accountUsed', fn(string $status) => (
				$this->isReactivated($status) === FALSE or
				RegisterLib::isAccountNumberUsed($this['accountNumber'], $this) === FALSE
			))
			// Au livre des recettes, le cahier réactivé sur un compte de caisse pris quitte d'office son 53
			// (`RegisterLib::isAccountReplaced()`), et l'OD qui suit attend les à-nouveaux comme un changement de compte
			->addAfterCheck('openingBalance', fn(string $status) => (
				$this->isCashAccountLeftByReactivation($status) === FALSE or
				$this->isOpeningBalanceWaited() === FALSE
			));

		$l->property('paymentMethod')
			->replaceCheck(function(\payment\Method &$eMethod) {

				$cMethod = RegisterLib::getPaymentMethods(\structure\Structure::getConnected());

				if($eMethod->empty() or $cMethod->offsetExists($eMethod['id']) === FALSE) {
					return FALSE;
				}

				// Le compte que reçoit le cahier se déduit du mode (`RegisterLib::getAccountClass()`)
				$eMethod = $cMethod[$eMethod['id']];

				return TRUE;

			})
			// Le formulaire remplace déjà l'envoi par l'appel à importer la banque, mais l'envoi se contourne
			->addAfterCheck('bank', function(\payment\Method $eMethod) {

				$partner = RegisterLib::getPartnerByMethod($eMethod);

				if($partner === NULL or RegisterLib::hasBankOperations()) {
					return TRUE;
				}

				$this['partnerWithoutBank'] = $partner;
				$this['cBankAccount'] = \bank\BankAccountLib::getAll();

				return FALSE;

			});

		// La valeur enregistrée se lit avant que la construction la remplace : celle du compte vient après
		$l->property('hasAccounts')
			// Renoncer aux numéros viderait le compte, et la part du cahier sur le 53 y resterait sans OD. Le passage en 517
			// ou 511 l'écrit (`RegisterLib::update()`), d'abord (décision du 23/11). Un cahier qui a déjà renoncé n'est pas repris
			->addAfterCheck('stripeCash', function(bool $hasAccounts) {

				if(
					$hasAccounts or
					$this->exists() === FALSE
				) {
					return TRUE;
				}

				$this->expects(['hasAccounts']);

				return (
					$this['hasAccounts'] === FALSE or
					$this->isStripeOnCashAccount() === FALSE
				);

			})
			->addAfterCheck('resumed', function(bool $hasAccounts) {

				if($hasAccounts === FALSE or $this->exists() === FALSE) {
					$this['accountsResumed'] = FALSE;
					return TRUE;
				}

				$this->expects(['hasAccounts']);

				$this['accountsResumed'] = ($this['hasAccounts'] === FALSE);

				return TRUE;

			});

		$l->property('accountNumber')
			->addAfterCheck('accounts', function(?string &$accountNumber, \PropertyList $l) {

				// Refusé, `hasAccounts` n'est pas construit : `keepAccounts()` lèverait au lieu de laisser son message
				$l->skipIfInvalid('hasAccounts');

				if($l->isBuilt('hasAccounts') === FALSE) {
					$this->keepAccounts();
				}

				if($this['hasAccounts']) {

					// Que des chiffres : le numéro sert de préfixe aux comptes qu'il couvre (`RegisterLib::isAccountNumberUsed()`)
					return (
						$accountNumber !== NULL and
						ctype_digit($accountNumber) and
						\account\AccountLabelLib::isFromClasses($accountNumber,  CashSetting::CLASSES)
					);

				} else {

					// Un numéro gardé sans comptabilité échapperait aux contrôles et serait proposé à un autre cahier
					$accountNumber = NULL;
					return TRUE;

				}

			})
			// Deux cahiers actifs sur un même compte confondraient leurs soldes : refusé avant le compte employé,
			// parce que le compte d'un autre cahier porte aussi des écritures
			->addAfterCheck('held', function(?string $accountNumber, \PropertyList $l) {

				if($this->isAccountNumberTaken($accountNumber) === FALSE) {
					return TRUE;
				}

				$this['eRegisterHolder'] = RegisterLib::getActiveByAccountNumber($accountNumber, $this);

				if($this['eRegisterHolder']->empty()) {
					return TRUE;
				}

				$this['eAccountProposed'] = $this->getAccountProposed($l);

				return FALSE;

			})
			// Un compte qui porte déjà des écritures donnerait au cahier un solde qu'il n'a pas compté
			->addAfterCheck('used', function(?string $accountNumber, \PropertyList $l) {

				if(
					$this->isAccountNumberTaken($accountNumber) === FALSE or
					RegisterLib::isAccountNumberUsed($accountNumber, $this) === FALSE
				) {
					return TRUE;
				}

				// Le grand livre filtre par préfixe, comme le refus : il montre les écritures du compte et de ses sous-comptes
				$this['accountLabelUsed'] = $accountNumber;
				$this['eFinancialYearUsed'] = RegisterLib::getFinancialYearUsed($accountNumber, $this);
				$this['eAccountProposed'] = $this->getAccountProposed($l);

				return FALSE;

			})
			// Un cahier Stripe ne prend jamais le 53, quel que soit le régime, relié ou non (décision du 23/11) : son solde
			// peut devenir négatif dès sa liaison. Ni à sa création, ni en changeant de compte, ce qui couvre la reprise
			// des numéros (`accountsResumed`). Un cahier qui y était avant cette règle le garde tant qu'il n'en change pas
			->addAfterCheck('stripeCashCreate', function(?string $accountNumber, \PropertyList $l) {

				if(
					$accountNumber === NULL or
					$this->exists() or
					$l->isBuilt('paymentMethod') === FALSE
				) {
					return TRUE;
				}

				return (
					$this->requireStripe() === FALSE or
					self::isCashAccountNumber($accountNumber) === FALSE
				);

			})
			->addAfterCheck('stripeCash', function(?string $accountNumber) {

				if(
					$accountNumber === NULL or
					$this->exists() === FALSE or
					$this->isAccountNumberChanged($accountNumber) === FALSE
				) {
					return TRUE;
				}

				return (
					$this->requireStripe() === FALSE or
					self::isCashAccountNumber($accountNumber) === FALSE
				);

			})
			// La part du cahier sur le 53 le suit sur son nouveau compte (`RegisterLib::update()`). Un exercice qui attend
			// ses à-nouveaux ne porte pas encore celle de l'exercice clos : ils la remettraient ensuite sur le 53
			->addAfterCheck('openingBalance', function(?string $accountNumber) {

				if($this->isCashAccountLeft($accountNumber) === FALSE) {
					return TRUE;
				}

				return $this->isOpeningBalanceWaited() === FALSE;

			});

		// La case du report du solde initial (`RegisterLib::update()`). Seule la valeur qu'elle poste vaut accord : le
		// cast d'un booléen admettrait « false »
		$l->property('transferInitial')
			->replaceCast(function(mixed &$value): bool {
				$value = ($value === '1');
				return TRUE;
			})
			->replaceSet(function(bool $transferInitial): void {
				$this['transferInitial'] = $transferInitial;
			});

		// Sans colonne : les modes reçus vivent dans `RegisterMethod`, que `RegisterLib::update()` aligne sur la liste
		// construite ici. Le groupe de cases poste toujours un champ caché vide (`postEmpty`), sans quoi tout décocher ne
		// posterait rien ; un envoi sans lui n'est pas venu du formulaire.
		$l->property('paymentMethodsReceived')
			->replaceCast(function(mixed &$value): bool {

				if(is_array($value) === FALSE) {
					return FALSE;
				}

				$value = array_values(array_unique(array_map(intval(...), array_diff($value, ['']))));

				return TRUE;

			})
			// La liste se recalcule ici, jamais d'après ce que la page a préparé : l'envoi se contourne
			->replaceCheck(function(array $methods): bool {

				$cMethod = RegisterLib::getPaymentMethodsReceivable($this);

				return array_all($methods, fn(int $method) => $cMethod->offsetExists($method));

			})
			// Revu sous verrou à l'écriture : une ligne du brouillard qui garde un règlement d'un mode décoché ne le
			// rendrait plus à sa suppression
			->addAfterCheck('draft', function(array $methods): bool {

				$removed = array_values(array_diff(RegisterMethodLib::getByRegister($this), $methods));

				$this['cMethodDraft'] = \payment\MethodLib::askCollection(RegisterLib::getPaymentMethodsInDraft($this, $removed), \structure\Structure::getConnected());

				return $this['cMethodDraft']->empty();

			})
			->replaceSet(function(array $methods): void {
				$this['paymentMethodsReceived'] = $methods;
			});

		$l->property('feeAccountNumber')
			->addAfterCheck('class', function(?string &$feeAccountNumber) {

				if($feeAccountNumber === NULL) {
					return TRUE;
				}

				$this['isCashReceipts'] = RegisterLib::isCashReceipts();

				return \account\AccountLabelLib::isFromClass($feeAccountNumber, CashSetting::getFeeAccountClass($this['isCashReceipts']));

			});

		$l->property('bankAccountNumber')
			->addAfterCheck('accounts', function(?string &$bankAccountNumber, \PropertyList $l) {

				// Refusé, `hasAccounts` n'est pas construit : `keepAccounts()` lèverait au lieu de laisser son message
				$l->skipIfInvalid('hasAccounts');

				if($l->isBuilt('hasAccounts') === FALSE) {
					$this->keepAccounts();
				}

				// Facultatif à la création : il se renseigne aussi plus tard, depuis l'écran d'import de la précomptabilité
				if($this['hasAccounts'] and $l->for !== 'create') {

					return $bankAccountNumber !== NULL and \account\AccountLabelLib::isFromClasses($bankAccountNumber, CashSetting::BANK_CLASSES);

				} else {

					return $bankAccountNumber === NULL or \account\AccountLabelLib::isFromClasses($bankAccountNumber, CashSetting::BANK_CLASSES);

				}

			});

	}

}
?>
