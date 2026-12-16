<?php
namespace account;

/**
 * Base pour les tests d'intégration de la comptabilité.
 *
 * Principe :
 * - on se connecte à la base de la structure de référence, F1 du décor (`FixtureLib::F1`) ; la
 *   compta est multi-tenant, une base physique par structure ;
 * - chaque test tourne dans une transaction annulée en tearDown → rien ne persiste ;
 * - helpers financialYearByYear() / findFinancialYearByYear() pour récupérer un exercice réel.
 *
 * ⚠️ Les données de la structure #7, sur laquelle restent les tests qui déclarent
 * `const STRUCTURE = 7`, ne sont PAS gelées, contrairement à ce que ce commentaire a longtemps
 * affirmé. Les tests, eux, ne polluent rien : leur transaction est annulée. Mais les essais manuels
 * dans le produit écrivent pour de bon, dans le même exercice ouvert, et déplacent tout ce sur quoi
 * un test s'appuierait sans l'avoir posé lui-même.
 *
 * Vu en vrai le 2026-08-22 : BalanceSheetDepreciation exigeait une classe d'immobilisation portant
 * plus de 500 € de brut sur l'exercice ouvert. Il y en avait une, à 512 €. Une cession d'essai de
 * 750 € a fait passer la classe à -238 €, le test a levé une exception, et une exception interrompt le
 * fichier ET tous les suivants : 201 assertions ont disparu derrière un « 0 failed » rassurant.
 *
 * Un test pose donc l'état sur lequel il porte, il ne le cherche pas. Ce qui se lit sans être posé se
 * limite au décor : l'existence de la structure, d'un exercice, d'un compte au plan.
 *
 * Toutes les écritures compta partagent la même connexion (server = host:port), donc un seul
 * beginTransaction()/rollBack() couvre account + journal.
 *
 * Lancement : dev/test package=<package> file=<Fichier>
 */
abstract class AccountingTest extends \dev\TransactionTest {

	/** Structure de référence : F1 du décor, assujettie, à l'engagement, exercices 2024 et 2025 clos, 2026 ouvert */
	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	public function init(): void {

		// On se connecte à la base de la structure de référence
		// (static:: pour qu'une sous-classe puisse cibler une autre structure, ex livre des recettes)
		$this->eStructure = \structure\Structure::model()
			->select(['id', 'version', 'type', 'producerType', 'legalCountry', 'legalPostcode'])
			->whereId(static::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.static::STRUCTURE.' introuvable : sème le décor par structure/configure/fixtureAi write=1, ou importe la copie de production pour une structure réelle');
		}

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);

	}

	public function setUp(): void {

		parent::setUp();

		// Les tests choisissent l'assujettissement et l'exigibilité par le réglage du jour, et la lecture
		// à une date fait primer l'historique sur lui (getConfigurationForDate(), getVatChargeabilityByDate())
		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('IN', ['hasVat', 'vatChargeability'])
			->delete();

	}

	protected function getTransactionModel(): \ModuleModel {
		return \journal\Operation::model();
	}

	/**
	 * Le rollback défait la base, pas la mémoire. Un test qui crée un exercice puis le relit laisse
	 * dans les mémoïsations du Lib une liste qui contient l'exercice annulé : le test suivant la lit
	 * telle quelle et échoue sans rapport avec son objet. La purge suit donc le rollback.
	 *
	 * Le plan comptable obéit à la même règle : `AccountLib::deferred()` mémoïse les comptes d'un
	 * exercice pour la durée du processus, et seule `emptyCache()` l'invalide. Un test qui retire des
	 * comptes puis fait relire le plan laisse donc un plan amputé à toute la campagne, et la pièce
	 * d'un autre paquet sort ensuite avec une ligne sans compte, que l'import écarte. La purge vide
	 * le mémo entier, avec les comptes utilisés qu'il garde par structure, parce que sa clé porte
	 * aussi la date du Clock : un exercice annulé ou une date déplacée y laisseraient, pour toute la
	 * campagne, un plan que `getAll()` ne retrouve plus.
	 *
	 * Les journaux aussi : l'import à l'engagement crée le journal de banque à son premier règlement,
	 * et le mémo de `JournalCodeLib::deferred()` le garderait avec un id que le rollback a défait.
	 * De même pour les dépréciations que `DepreciationLib` mémorise par exercice : une clôture qui les
	 * lit vides les garderait vides pour le cas suivant qui en pose une.
	 *
	 * Et pour la connexion à la plateforme de facturation électronique, que le connecteur mémorise par
	 * structure : un partenaire posé dans la transaction y resterait après le rollback, et le cas suivant
	 * se croirait connecté. `\invoicing\PlatformLib::forget()` l'oublie pour la seule structure du cas,
	 * et cela suffit : aucun test qui dérive d'ici ne pose de partenaire pour une autre structure, et la
	 * fixture du connecteur qui en pose un vide déjà la mémoire de toutes les structures.
	 */
	public function tearDown(): void {

		parent::tearDown();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		\journal\JournalCodeLib::clearCache();
		\asset\ExpenseLib::emptyCache();
		\invoicing\PlatformLib::forget($this->eStructure);
		new \ReflectionProperty(\asset\DepreciationLib::class, 'cDepreciationByFinancialYear')->setValue(NULL, []);

		foreach(['cAccountByKey', 'usedByStructure'] as $property) {
			new \ReflectionProperty(\account\AccountLib::class, $property)->setValue(NULL, []);
		}

	}

	/**
	 * Récupère un exercice réel de la structure de référence par son année de début
	 * (élément vide si introuvable).
	 */
	protected function findFinancialYearByYear(string $year): \financialYear\FinancialYear {

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			if(str_starts_with($eFinancialYear['startDate'], $year)) {
				return $eFinancialYear;
			}
		}

		return new \financialYear\FinancialYear();

	}

	/**
	 * Parcourt les quatre régimes comptables et joue le scénario sur chacun.
	 *
	 * Le régime (`financialYear.accountingMode`) et l'assujettissement à la TVA
	 * (`structureConfiguration.hasVat`) sont deux axes indépendants : aucun des quatre cas n'est un
	 * cas particulier des autres, et rien ne se déduit de l'un sur l'autre — le micro-BA se tient
	 * très souvent en comptabilité complète.
	 *
	 * Passer par ce helper plutôt que d'énumérer les cas à la main : une consigne s'oublie, une
	 * boucle non. Deux défauts trouvés en recette le 29/08/2026 portaient sur des branches jamais
	 * exécutées — 120 € qui devenaient 100 sur une structure non assujettie, et dix trames livrées
	 * au livre des recettes dont huit étaient le doublon d'une autre.
	 *
	 * Le scénario reçoit ($accountingMode, $hasVat) et pose lui-même l'état dont il a besoin.
	 */
	protected function eachRegime(\Closure $scenario): void {

		$modes = [
			\financialYear\FinancialYear::ACCOUNTING,
			\financialYear\FinancialYear::CASH_RECEIPTS,
		];

		foreach($modes as $accountingMode) {

			foreach([TRUE, FALSE] as $hasVat) {
				$scenario($accountingMode, $hasVat);
			}

		}

	}

	/**
	 * Un refus d'invariant levé par le Lib en \NotExpectedAction, dans la transaction que le Lib a ouverte.
	 *
	 * Une page attrape l'action (Page.php) et c'est la fin de la requête, en fermant la connexion, qui annule cette
	 * transaction. Le test redescend la pile à l'étage où il l'a trouvée, sans rien valider : commit() ne s'adresse à
	 * la base qu'au dernier étage, qui reste celui du test, et toutes les écritures compta partagent sa connexion.
	 *
	 * Ce que le Lib a écrit avant de lever reste donc dans la transaction du test : le helper ne sert qu'à un refus
	 * qui lève avant toute écriture.
	 */
	protected function assertWriteRefused(\Closure $write, string $message): void {

		$stack = self::getStack();

		try {
			$write();
			$this->assertTrue(FALSE, $message);
		} catch(\NotExpectedAction) {

			for($level = self::getStack(); $level > $stack; $level--) {
				\journal\Operation::model()->commit();
			}

		}

	}

	private static function getStack(): int {
		return array_sum(array_column(\ModuleModel::getTransactionStates(), 'stack'));
	}

	/**
	 * Idem, mais lève une exception si l'exercice n'existe pas (pour les cas requis).
	 */
	protected function financialYearByYear(string $year): \financialYear\FinancialYear {

		$eFinancialYear = $this->findFinancialYearByYear($year);

		if($eFinancialYear->empty()) {
			throw new \Exception('Exercice '.$year.' introuvable sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

}
?>
