<?php
namespace bank;

/**
 * Le rapprochement sur les opérations bancaires (`CashflowUi::getSummarize()`) et dans la tête des
 * factures (`PreaccountingUi::getLinkToReconciliate()`).
 *
 * Sur les opérations bancaires, le rapprochement est mis en avant dans le corps de la page. Sans
 * paiement à rapprocher, il ne dit rien, ni là ni dans la tête des factures : l'absence du geste le dit
 * déjà (PU-6, tranché le 2026-10-27). La tête des factures, où la place manque, garde la forme courte.
 *
 * Tout se rend en mémoire, sans base : l'utilisateur et son rôle sont posés dans les caches de
 * connexion, comme dans `Annotation.t.php`.
 *
 * Lancement : dev/test package=bank file=ReconciliateLink
 */
class ReconciliateLinkTest extends \Test {

	/** Un identifiant d'utilisateur fictif, hors de ceux de la base. */
	const USER = 910101;

	private \structure\Structure $eStructure;
	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;
	private ?\structure\Structure $eStructureConnectedInitial;

	public function init() {

		$this->eStructure = new \structure\Structure([
			'id' => 910101,
			'type' => \structure\Structure::PRODUCER,
		]);

	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();
		$this->eStructureConnectedInitial = self::getStructureConnected()->getValue();

		\structure\Structure::setConnected($this->eStructure);

	}

	/**
	 * Les caches sont des propriétés de processus, que le rollback n'annule pas : un utilisateur fictif
	 * laissé connecté suivrait les méthodes et les fichiers suivants.
	 */
	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		self::getStructureConnected()->setValue(NULL, $this->eStructureConnectedInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private static function getMemberCache(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');

	}

	private static function getStructureConnected(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\Structure::class, 'eStructureConnected');

	}

	private function connectAs(string $accounting): void {

		\user\ConnectionLib::setOnline(new \user\User(['id' => self::USER]));

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => $accounting,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [self::USER => new \Collection([$this->eStructure['id'] => $eMember])] + ($property->getValue() ?? []));

	}

	private function getSummarize(int $nSuggestion, bool $hasCashflow): string {
		return new CashflowUi()->getSummarize($this->eStructure, new BankAccount(), $nSuggestion, $hasCashflow);
	}

	public function testSuggestionsKeepTheirFullLabel(): void {

		$this->connectAs(\structure\Role::FULL);

		$summarize = $this->getSummarize(3, TRUE);

		$this->assertTrue(str_contains(html_entity_decode($summarize), 'href="'.\preaccounting\ReconciliateUi::url('bank', source: 'all').'"'), 'le rapprochement s\'ouvre depuis le corps, en disant qu\'on vient de la banque, sur tous les onglets : '.$summarize);

	}

	public function testOperationsWithoutSuggestionSayNothing(): void {

		$this->connectAs(\structure\Role::FULL);

		$summarize = $this->getSummarize(0, TRUE);

		// Le nœud reste, masqué, pour que la réponse d'un geste puisse y poser la tuile (`ReconciliateUi::getRefresh()`)
		$this->assertTrue(str_contains($summarize, 'id="reconciliate-link-payment" class="mb-2 hide"'), 'la tuile se rend masquée : '.$summarize);
		$this->assertFalse(str_contains($summarize, '<a '), 'sans rien à cliquer : '.$summarize);

	}

	public function testNoOperationSaysNothing(): void {

		$this->connectAs(\structure\Role::FULL);

		$this->assertEquals('', $this->getSummarize(0, FALSE), 'un compte sans opération ne parle pas de rapprochement');

	}

	public function testLimitedAccessSaysNothing(): void {

		$this->connectAs(\structure\Role::LIMITED);

		$this->assertEquals('', $this->getSummarize(3, TRUE), 'qui ne gère pas la comptabilité ne voit pas le rapprochement');

	}

	public function testFireOnlyWithSuggestions(): void {

		$this->assertEquals('', \preaccounting\PreaccountingUi::getLinkToReconciliate($this->eStructure, 0, 'btn-secondary', 'bank'), 'sans paiement à rapprocher, rien');

		$link = \preaccounting\PreaccountingUi::getLinkToReconciliate($this->eStructure, 3, 'btn-secondary', 'bank');

		$this->assertTrue(str_contains($link, '<a '), 'avec des paiements à rapprocher, un lien : '.$link);

	}

	public function testInvoicesHeadKeepsTheShortForm(): void {

		$link = \preaccounting\PreaccountingUi::getLinkToReconciliate($this->eStructure, 3, 'btn-outline-secondary', 'invoice', short: TRUE);

		$this->assertDiffer(\preaccounting\PreaccountingUi::getLinkToReconciliate($this->eStructure, 3, 'btn-outline-secondary', 'invoice'), $link, 'la tête des factures a sa forme courte');

	}

}
?>
