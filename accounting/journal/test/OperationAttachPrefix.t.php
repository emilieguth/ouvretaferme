<?php
namespace journal;

/**
 * Les classes de comptes que la recherche d'écritures à rattacher écarte, et ce qu'elles sont.
 *
 * `OperationLib::getForAttachQuery()` reçoit du client la liste des préfixes à exclure : le panneau
 * de rattachement y met `512` pour que les contreparties de banque ne se proposent pas elles-mêmes
 * (`bank/static/js/cashflow.js`). Le filtre composait ce préfixe dans du SQL écrit à la main
 * (`new \Sql('m1.accountLabel NOT LIKE "'.$prefix.'%"')`), si bien qu'un guillemet posté refermait
 * le littéral : `excludedPrefix=512" OR "1"="1` levait le filtre, `excludedPrefix="` rendait une
 * erreur SQL, pour tout porteur du rôle comptable en observation.
 *
 * Les deux derniers cas sont le verrou : un préfixe est une **valeur**, jamais de la syntaxe. Ils
 * échouent sur la forme d'avant, le premier en écartant moins que la valeur ne le demande, le second
 * en levant.
 *
 * La recherche par mots-clés n'est pas éprouvée ici : elle passe par un `MATCH … AGAINST`, que
 * l'index fulltext ne voit pas pour les lignes posées dans la transaction du test.
 *
 * Lancement : dev/test package=journal file=OperationAttachPrefix
 */
class OperationAttachPrefixTest extends \bank\BankFixtureTest {

	/** Une charge et une contrepartie de banque : deux classes, dont une seule est exclue à la fois. */
	private const ACCOUNT_CHARGE = '627';

	private const AMOUNT = 42.00;

	private int $cashflow;
	private string $hashCharge;
	private string $hashBank;

	/**
	 * Les pièces sont posées dans `setUp()`, où la transaction du harnais a commencé : ce qui serait
	 * créé dans `init()` resterait en base.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->cashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -self::AMOUNT, 'Rattachement par préfixe')['id'];

		$this->hashCharge = $this->createUnbalancedOperation(self::ACCOUNT_CHARGE)['hash'];
		$this->hashBank = $this->createUnbalancedOperation(\account\AccountSetting::BANK_ACCOUNT_CLASS)['hash'];

	}

	/**
	 * Ce que la recherche lit sans le poser : l'exercice ouvert qui porte les écritures, le journal
	 * des achats qu'elles citent, et les deux comptes du plan qu'elles prennent.
	 */
	private function requirePrefixDecor(): bool {

		return (
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->assertTrue($this->getJournalCode(-1.0)->notEmpty(), 'la structure '.static::STRUCTURE.' porte le journal des achats')
		);

	}

	/**
	 * Une écriture d'un seul poste, donc déséquilibrée : c'est à cette condition que la recherche la
	 * propose au rattachement.
	 */
	private function createUnbalancedOperation(string $class): Operation {

		return OperationLib::createFromValues([
			'financialYear' => $this->getFinancialYear()['id'],
			'date' => \Clock::date(),
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'journalCode' => $this->getJournalCode(-self::AMOUNT)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Écriture du décor des préfixes ('.$class.')',
			'type' => Operation::DEBIT,
			'amount' => self::AMOUNT,
		]);

	}

	/**
	 * Les écritures que la recherche propose pour l'opération bancaire du décor, indexées par hash.
	 *
	 * @param string[] $excludedPrefix
	 */
	private function getForPrefixes(array $excludedPrefix): \Collection {

		return OperationLib::getForAttachQuery(
			\bank\CashflowLib::getById($this->cashflow),
			new \Search([
				'query' => '',
				'thirdParty' => new \thirdParty\ThirdParty(),
				'excludedOperationIds' => [],
				'excludedPrefix' => $excludedPrefix,
			])
		);

	}

	public function testNoPrefixKeepsEveryClass(): void {

		if($this->requirePrefixDecor() === FALSE) {
			return;
		}

		$cOperation = $this->getForPrefixes([]);

		$this->assertTrue($cOperation->offsetExists($this->hashCharge), 'sans préfixe exclu, la charge est proposée');
		$this->assertTrue($cOperation->offsetExists($this->hashBank), 'sans préfixe exclu, la contrepartie de banque est proposée');

	}

	public function testPrefixExcludesItsClassOnly(): void {

		if($this->requirePrefixDecor() === FALSE) {
			return;
		}

		$cOperation = $this->getForPrefixes([\account\AccountSetting::BANK_ACCOUNT_CLASS]);

		$this->assertFalse($cOperation->offsetExists($this->hashBank), 'le préfixe 512 écarte la contrepartie de banque');
		$this->assertTrue($cOperation->offsetExists($this->hashCharge), 'le préfixe 512 laisse la charge');

	}

	/** Le client en envoie une liste, séparée par des virgules : chacun retire sa classe. */
	public function testPrefixesStack(): void {

		if($this->requirePrefixDecor() === FALSE) {
			return;
		}

		$cOperation = $this->getForPrefixes([\account\AccountSetting::BANK_ACCOUNT_CLASS, self::ACCOUNT_CHARGE]);

		$this->assertFalse($cOperation->offsetExists($this->hashBank), 'deux préfixes écartent la contrepartie de banque');
		$this->assertFalse($cOperation->offsetExists($this->hashCharge), 'deux préfixes écartent aussi la charge');

	}

	/**
	 * Un préfixe ne peut pas ajouter de condition à la requête : il ne vaut que pour lui-même, et
	 * aucun compte ne commence par cette suite, donc rien n'est écarté.
	 *
	 * La valeur n'est pas la tautologie qu'on écrirait d'instinct : `512" OR "1"="1` rend le filtre
	 * toujours vrai, c'est-à-dire n'écarte rien, ce qu'un préfixe introuvable fait déjà. Elle passe
	 * donc des deux côtés du correctif et ne prouve rien. Celle-ci **referme** le littéral pour en
	 * ouvrir un second : sur la forme d'avant, la charge disparaissait de la liste sans que personne
	 * ne l'ait demandé.
	 */
	public function testInjectedPrefixCannotAddACondition(): void {

		if($this->requirePrefixDecor() === FALSE) {
			return;
		}

		$cOperation = $this->getForPrefixes(['x" AND m1.accountLabel NOT LIKE "'.self::ACCOUNT_CHARGE]);

		$this->assertTrue($cOperation->offsetExists($this->hashCharge), 'le préfixe ne referme pas son littéral pour exclure la charge');
		$this->assertTrue($cOperation->offsetExists($this->hashBank), 'et n\'écarte rien d\'autre');

	}

	/** Un guillemet seul refermait le littéral et faisait échouer la requête entière. */
	public function testQuoteAloneDoesNotBreakTheQuery(): void {

		if($this->requirePrefixDecor() === FALSE) {
			return;
		}

		$cOperation = $this->getForPrefixes(['"']);

		$this->assertTrue($cOperation->offsetExists($this->hashBank), 'un guillemet seul est un préfixe qu\'aucun compte ne porte');
		$this->assertTrue($cOperation->offsetExists($this->hashCharge), 'la requête rend son résultat au lieu de lever');

	}

}
?>
