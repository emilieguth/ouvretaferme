<?php
namespace cash;

/**
 * Ce que la page du cahier prépare pour la tuile « À valider » et le panneau de validation
 * (`accounting/cash/page/index.p.php`) : `importAndCloseOffered`, `closingNegative` et `closingDrafts`, lus sur le
 * cahier courant. Les calculs eux-mêmes sont jugés sans base dans `ClosingSuggestions` ; ici, la route. Elle ramène
 * aussi un mois demandé hors de la vie du cahier à son mois d'entrée, dont la frise a la case.
 *
 * Le décor : un cahier d'espèces ouvert à zéro, une vente encore à importer et, le lendemain, une sortie que le
 * brouillard seul ne couvre pas. Un comptable complet se voit offrir « Importer et valider », et la validation se juge
 * alors après l'import, qui remonte la caisse ; un comptable en lecture ne peut pas importer, et la validation se juge
 * sur le brouillard seul, qui passe sous zéro.
 *
 * La route s'exécute comme le navigateur l'appelle, sous un membre fictif dont le rôle comptable est posé dans le
 * cache de `MemberLib` (précédent : `PanelReader`).
 *
 * Lancement : dev/test package=cash file=ClosingPageData
 */
class ClosingPageDataTest extends RegisterFixtureTest {

	/** Un identifiant d'utilisateur fictif, hors de ceux de la base. */
	const USER = 910602;

	private \user\User $eUserInitial;
	private ?array $cMemberOnlineInitial;

	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Les caches sont des propriétés de processus, que le rollback n'annule pas : un utilisateur fictif
	 * laissé connecté suivrait les méthodes et les fichiers suivants.
	 */
	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testTheValidationIsJudgedAfterTheImportOnlyWhenOffered(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();

		$eRegister = $this->createRegisterOpen();
		$this->createSale(18.40, $date);

		// Sans build() : le décor pose la sortie entière, sans formulaire
		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => date('Y-m-d', strtotime($date.' + 1 day')),
			'type' => Cash::DEBIT,
			'source' => Cash::BUY_MANUAL,
			'amountIncludingVat' => 10.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]));

		$this->connectAs(\structure\Role::FULL);

		$eRegisterFull = $this->executeRegister($eRegister);

		if($this->assertDecorPresent($eRegisterFull->notEmpty() and $eRegisterFull['suggestionsUntilClose'] === 1, 'la page lit le cahier du décor, et la vente à importer avant la validation proposée') === FALSE) {
			return;
		}

		$this->assertTrue($eRegisterFull['importAndCloseOffered'], 'un comptable complet se voit offrir « Importer et valider »');
		$this->assertEquals(NULL, $eRegisterFull['importDraft']['negative'], 'la vente importée remonte la caisse avant la sortie');
		$this->assertFalse($eRegisterFull['closingNegative']['negative'], 'la validation se juge après l\'import : rien ne la retient');
		$this->assertEquals(1, $eRegisterFull['closingDrafts'], 'la tuile compte la sortie du brouillard');

		$this->connectAs(\structure\Role::LIMITED);

		$eRegisterReader = $this->executeRegister($eRegister);

		$this->assertFalse($eRegisterReader['importAndCloseOffered'], 'un comptable en lecture ne se voit pas offrir le geste');
		$this->assertTrue($eRegisterReader['closingNegative']['negative'], 'la validation se juge sur le brouillard seul, qui passe sous zéro');
		$this->assertEquals(1, $eRegisterReader['closingDrafts'], 'la tuile compte le même brouillard');

	}

	/**
	 * Un mois d'avant la première opération ou d'après le mois en cours n'a pas d'année dans la frise : la page ouvre le
	 * mois d'entrée du cahier, et le retient pour la visite suivante.
	 */
	public function testAMonthOutsideTheRegisterOpensItsEntryMonth(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();

		$eRegister = $this->createRegisterOpen();

		// Sans build() : le décor pose l'entrée entière, sans formulaire
		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::CREDIT,
			'source' => Cash::SELL_MANUAL,
			'amountIncludingVat' => 10.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]));

		$this->connectAs(\structure\Role::FULL);

		foreach(['2019-01', '2030-05'] as $month) {

			$eRegisterPage = $this->executeRegister($eRegister, ['month' => $month]);

			if($this->assertDecorPresent($eRegisterPage->notEmpty(), 'la page lit le cahier du décor') === FALSE) {
				return;
			}

			$this->assertEquals(substr($date, 0, 7), $eRegisterPage['selectedMonth'], $month.' ouvre le mois du brouillon');
			$this->assertEquals(substr($date, 0, 7), Register::model()->select('selectedMonth')->whereId($eRegister['id'])->getValue('selectedMonth'), $month.' n\'est pas retenu pour la visite suivante');

		}

	}

	/**
	 * Un mois fini dont le dernier brouillon tombe avant la fin : la validation va au dernier jour du mois, que le bouton
	 * du mois et le panneau qu'il ouvre nomment tous deux, et non le jour du brouillon (décidé le 2026-12-08). La vue
	 * rend les deux depuis la même préparation.
	 */
	public function testThePanelNamesTheDateOfTheMonthButton(): void {

		$this->setAdminOnline();

		$eRegister = $this->createRegisterOpen();

		$month = substr(CashUi::getFirstDate(), 0, 7);
		$draftDate = $month.'-10';

		// Sans build() : le décor pose l'entrée entière, sans formulaire
		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $draftDate,
			'type' => Cash::CREDIT,
			'source' => Cash::SELL_MANUAL,
			'amountIncludingVat' => 10.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]));

		$this->connectAs(\structure\Role::FULL);

		$data = $this->executePage($eRegister, ['month' => $month]);

		if($this->assertDecorPresent($data !== NULL and $data->flow === FALSE, 'la page lit le cahier du décor, mois par mois') === FALSE) {
			return;
		}

		$eRegisterPage = $data->eRegisterCurrent;
		$closing = CashUi::getClosingState($eRegisterPage, $data->ccCash, $data->monthData, $data->search);

		$this->assertEquals(date('Y-m-t', strtotime($draftDate)), $closing['closeDate'], 'la validation va à la fin du mois');

		$button = new CashUi()->getMonthAction($eRegisterPage, $closing, $data->selectedMonth);
		$panel = new CashUi()->getClosing($eRegisterPage, $data->ccCash, $data->monthData, $data->search);

		$this->assertTrue(str_contains($button, \util\DateUi::textual($closing['closeDate'], \util\DateUi::DAY_MONTH)), 'le bouton de la page dit la fin du mois');
		$this->assertTrue(str_contains($panel, \util\DateUi::textual($closing['closeDate'])), 'le panneau dit le même jour');
		$this->assertFalse(str_contains($button, \util\DateUi::textual($draftDate, \util\DateUi::DAY_MONTH)) or str_contains($panel, \util\DateUi::textual($draftDate)), 'ni l\'un ni l\'autre ne cite le jour du brouillon');

	}

	/** Le cahier courant de la page `/@/cahier-de-caisse`, tel que la route le prépare pour la vue. */
	private function executeRegister(Register $eRegister, array $input = []): Register {

		$data = $this->executePage($eRegister, $input);

		return ($data === NULL) ? new Register() : $data->eRegisterCurrent;

	}

	/** Ce que la route de la page `/@/cahier-de-caisse` prépare pour la vue, NULL si elle n'en rend pas. */
	private function executePage(Register $eRegister, array $input = []): ?\stdClass {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), et la page lit GET()
		$request = ['register' => (string)$eRegister['id'], 'structure' => (string)static::STRUCTURE] + $input;

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@/cahier-de-caisse'), new \stdClass());
		} catch(\ViewAction $action) {
			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		return NULL;

	}

	/** Un membre de la structure au rôle comptable donné, posé dans le cache de `MemberLib` : les droits se lisent par la chaîne du produit. */
	private function connectAs(string $accounting): void {

		\user\ConnectionLib::setOnline(new \user\User(['id' => self::USER]));

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => $accounting,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		self::getMemberCache()->setValue(NULL, [self::USER => new \Collection([$this->eStructure['id'] => $eMember])] + ($this->cMemberOnlineInitial ?? []));

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

}
?>
