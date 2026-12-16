<?php
namespace security;

/**
 * Les refus d'un compte connecté, relus dans le journal des erreurs : une heure se recalcule en entier, rejouée sans
 * compter deux fois, la veille se recalcule à 6 h, seules les formes que le code produit comptent, la structure vient de
 * l'adresse, du message ou de l'élément, et le résumé quotidien ne dit qu'un nombre.
 *
 * Le journal est garni au 20/08/2026, dans la transaction du test, que le journal des erreurs partage avec les refus
 * sur la base commune. La copie de production de la dev ne porte pas cette journée : le décor l'efface d'abord, dans la
 * même transaction. Les comptes et les structures sont des identifiants qu'aucune ligne de la dev ne porte, le relevé
 * ne lisant rien d'eux.
 *
 * Lancement : dev/test package=security file=Refusal
 */
class RefusalTest extends \dev\TransactionTest {

	const USER = 99000001;
	const USER_OTHER = 99000002;
	const STRUCTURE = 99000101;
	const DAY = '2026-08-20';
	const HOUR = '2026-08-20 04:00:00';

	private array $thresholdsSaved;

	protected function getTransactionModel(): \ModuleModel {
		return Refusal::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->thresholdsSaved = SecuritySetting::$thresholds;
		SecuritySetting::$thresholds = ['refusalStructures' => 3];

		// Écritures directes sur les modèles : chaque cas compte ce qu'il pose à partir de tables vides sur sa journée, et
		// une base de dev rechargée depuis la production en porte déjà. Rien à valider sur un vidage que le tearDown annule.
		Refusal::model()->whereId('>', 0)->delete();

		\dev\Error::model()
			->where('createdAt', '>=', '2026-08-19 00:00:00')
			->where('createdAt', '<', '2026-08-22 00:00:00')
			->delete();

	}

	public function tearDown(): void {

		SecuritySetting::$thresholds = $this->thresholdsSaved;

		parent::tearDown();

	}

	/**
	 * Une ligne du journal telle que `\dev\ErrorPhpLib` l'écrit pour un refus. Écrite sur le modèle, sans build() : le
	 * journal n'a pas de Lib d'écriture, et le décor pose aussi les lignes que le relevé doit écarter.
	 */
	private function error(string $message, string $path, ?int $user = self::USER, string $createdAt = '2026-08-20 04:10:00', string $mode = 'http', string $type = \dev\Error::UNEXPECTED): void {

		$eError = new \dev\Error([
			'message' => $message,
			'app' => 'main',
			'data' => [],
			'user' => ($user === NULL) ? new \user\User() : new \user\User(['id' => $user]),
			'mode' => $mode,
			'type' => $type,
			'request' => 'www.ouvretaferme.org'.$path,
			'createdAt' => $createdAt,
			'status' => \dev\Error::OPEN,
		]);

		\dev\Error::model()->insert($eError);

	}

	private function refusals(): array {

		$refusals = [];

		$cRefusal = Refusal::model()
			->select(Refusal::getSelection())
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cRefusal as $eRefusal) {
			$refusals[] = [$eRefusal['user']['id'], $eRefusal['structure']->empty() ? NULL : $eRefusal['structure']['id'], $eRefusal['module'], $eRefusal['hour'], $eRefusal['count']];
		}

		return $refusals;

	}

	public function testHourIsCountedByUserStructureAndModule(): void {

		$this->error('Data access is not allowed: selling\\Sale #12 (can not validate canRead)', '/ferme/'.self::STRUCTURE.'/ventes');
		$this->error('Data access is not allowed: selling\\Sale #13 (can not validate canWrite)', '/ferme/'.self::STRUCTURE.'/ventes');
		$this->error('Data access is not allowed: ', '/ferme/'.self::STRUCTURE.'/abonnement');
		$this->error('Data access is not allowed: Not member', '/ferme/'.self::STRUCTURE.'/equipe');
		$this->error('Data access is not allowed', '/groupe/'.(self::STRUCTURE + 1));
		$this->error('Data access is not allowed: selling\\Sale #12 (can not validate canRead)', '/ferme/'.self::STRUCTURE.'/ventes', createdAt: '2026-08-20 05:00:00');

		RefusalLib::pour(self::HOUR);

		$this->assertEquals([
			[self::USER, self::STRUCTURE, 'selling\\Sale', self::HOUR, 2],
			[self::USER, self::STRUCTURE, NULL, self::HOUR, 2],
			[self::USER, self::STRUCTURE + 1, NULL, self::HOUR, 1],
		], $this->refusals(), 'le refus sans argument et le texte fixe comptent, l\'heure suivante non');

	}

	/**
	 * Seules les lignes que le code écrit pour un refus d'un compte, sur le web, comptent : le mode `cli` ne se pose
	 * que par la ligne de commande, tout autre est l'en-tête du client et compte.
	 */
	public function testOnlyRefusalsOfAnAccountOnTheWebAreCounted(): void {

		$path = '/ferme/'.self::STRUCTURE.'/ventes';

		$this->error('Data access is not allowed: selling\\Sale #12', $path, mode: 'com.duckduckgo.mobile.android');
		$this->error('Data access is not allowed: selling\\Sale #12', $path, mode: 'cli');
		$this->error('Data access is not allowed: selling\\Sale #12', $path, user: NULL);
		$this->error('Data access is not allowed: selling\\Sale #12', $path, type: \dev\Error::EXCEPTION);

		RefusalLib::pour(self::HOUR);

		$this->assertEquals([[self::USER, self::STRUCTURE, 'selling\\Sale', self::HOUR, 1]], $this->refusals());

	}

	public function testMessageMustHaveTheFormOfTheCode(): void {

		$this->assertDiffer(NULL, RefusalLib::read('Data access is not allowed: ', '/'), 'NotAllowedAction() sans argument');
		$this->assertDiffer(NULL, RefusalLib::read('Data access is not allowed:', '/'), 'le même, relu par le modèle sans son espace finale');
		$this->assertDiffer(NULL, RefusalLib::read('Data access is not allowed: shop\\Point (can not validate canCreate)', '/'), 'un élément neuf, sans identifiant');
		$this->assertDiffer(NULL, RefusalLib::read('Data access is not allowed: Rating without consent', '/'), 'un texte fixe');

		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: '."\n", '/'), 'un saut de ligne final');
		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: Origin https://x.example.org does not match host www.ouvretaferme.org', '/'));
		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: Property selling\\Sale::x not allowed for quick update', '/'));
		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: Not member of anything', '/'), 'un texte fixe se lit en entier');
		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: selling\\Sale #12 (can not validate canRead) x', '/'));
		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: structure\\Structure #99999999999', '/')['structure'], 'une structure au-delà de la colonne');

	}

	/**
	 * Une ligne écrite par le vrai chemin du journal, sous une adresse de ferme, puis remise sur chaque colonne que le
	 * relevé filtre à l'état d'un refus compté : seul son message, tel que le journal l'a gardé, décide. Ce que le journal
	 * tire ou non du message pour les autres colonnes ne change donc rien à ce que le cas prouve.
	 */
	private function journal(string $message): \dev\Error {

		$eErrorLast = \dev\Error::model()
			->select(['id'])
			->sort(['id' => SORT_DESC])
			->get();

		$_SERVER['HTTP_HOST'] = 'www.ouvretaferme.org/ferme/'.self::STRUCTURE;

		ob_start();

		try {
			\dev\ErrorPhpLib::handleFromBacktrace(debug_backtrace(), $message);
		} finally {
			ob_end_clean();
			unset($_SERVER['HTTP_HOST']);
		}

		$eError = \dev\Error::model()
			->select(['id'])
			->whereId('>', $eErrorLast->empty() ? 0 : $eErrorLast['id'])
			->get();

		if($eError->notEmpty()) {

			// Écriture directe : le journal n'a pas de Lib d'écriture. Sous un test, il pose l'heure par NOW() de la base
			// et le mode de la ligne de commande, et overrideUser(), qui choisirait le compte, ne se retire plus du processus
			\dev\Error::model()->update($eError, [
				'user' => new \user\User(['id' => self::USER]),
				'mode' => 'http',
				'type' => \dev\Error::UNEXPECTED,
				'createdAt' => '2026-08-20 04:20:00',
			]);

		}

		return $eError;

	}

	/**
	 * Un refus qui recopie l'en-tête `Origin` du client passe par le journal comme tout refus. Le client y écrit ce qu'il
	 * veut, un JSON qui imite les colonnes du journal compris : n'ayant pas la forme que le code produit, il n'est jamais
	 * compté, quel que soit le compte, l'heure ou le mode que la ligne porte.
	 */
	public function testForgedOriginIsNotCounted(): void {

		$eError = $this->journal('Data access is not allowed: Origin x|{"user":'.self::USER_OTHER.',"createdAt":"2026-08-20 04:20:00","mode":"http"}');

		if($this->assertDecorPresent($eError->notEmpty(), 'le journal écrit la ligne forgée, au plus 10 erreurs par processus') === FALSE) {
			return;
		}

		RefusalLib::pour(self::HOUR);

		$this->assertEquals([], $this->refusals());

	}

	/**
	 * Le témoin du cas précédent : la même ligne, avec le message d'un refus du code, est comptée.
	 */
	public function testRefusalWrittenByTheJournalIsCounted(): void {

		$eError = $this->journal('Data access is not allowed: ');

		if($this->assertDecorPresent($eError->notEmpty(), 'le journal écrit la ligne du refus, au plus 10 erreurs par processus') === FALSE) {
			return;
		}

		RefusalLib::pour(self::HOUR);

		$this->assertEquals([[self::USER, self::STRUCTURE, NULL, self::HOUR, 1]], $this->refusals());

	}

	public function testStructureComesFromTheAddressTheMessageOrTheElement(): void {

		$this->assertEquals(self::STRUCTURE, RefusalLib::read('Data access is not allowed: ', 'www.ouvretaferme.org/ferme/'.self::STRUCTURE)['structure']);
		$this->assertEquals(self::STRUCTURE, RefusalLib::read('Data access is not allowed: ', 'www.ouvretaferme.org/groupe/'.self::STRUCTURE.'?tab=1')['structure']);
		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: ', 'www.ouvretaferme.org/vente/1?origin=/ferme/'.self::STRUCTURE.'/')['structure'], 'une query ne choisit pas la structure');
		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: ', 'www.ouvretaferme.org/fermette/'.self::STRUCTURE)['structure']);
		$this->assertEquals(NULL, RefusalLib::read('Data access is not allowed: ', 'www.ouvretaferme.org/ferme/99999999999/x')['structure'], 'au-delà de la colonne, sans structure');
		$this->assertEquals(['module' => 'plant\\Plant', 'element' => 2000000090, 'structure' => self::STRUCTURE], RefusalLib::read('Data access is not allowed: plant\\Plant #2000000090 (can not validate canRead)', 'www.ouvretaferme.org/ferme/'.self::STRUCTURE.'/plante/2000000090'), 'une espèce d\'une structure, à dix chiffres, sous une adresse de ferme');

		$this->assertEquals(self::STRUCTURE, RefusalLib::read('Data access is not allowed: structure\\Structure #'.self::STRUCTURE.' (can not validate canManage)', 'www.ouvretaferme.org/vente/1')['structure']);

		$refusal = RefusalLib::read('Data access is not allowed: selling\\Sale #12 (can not validate canRead)', 'www.ouvretaferme.org/vente/12');
		$this->assertEquals(['module' => 'selling\\Sale', 'element' => 12, 'structure' => NULL], $refusal, 'l\'élément porte peut-être la structure');

		$this->assertEquals([], RefusalLib::getStructures('plant\\Variety', [1]), 'un module d\'une base de structure ne se lit pas depuis la base commune');
		$this->assertEquals([], RefusalLib::getStructures('selling\\Nothing', [1]), 'un module inconnu');

	}

	/**
	 * La structure lue sur une vente de la dev, la première qui en porte une : monter une vente coûterait plus que ce que
	 * le cas prouve.
	 */
	public function testStructureIsReadOnTheElement(): void {

		$eSale = \selling\Sale::model()
			->select(['id', 'structure'])
			->whereStructure('!=', NULL)
			->sort(['id' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($eSale->notEmpty(), 'une vente qui porte sa structure') === FALSE) {
			return;
		}

		$this->assertEquals([$eSale['id'] => $eSale['structure']['id']], RefusalLib::getStructures('selling\\Sale', [$eSale['id']]));

		$this->error('Data access is not allowed: selling\\Sale #'.$eSale['id'].' (can not validate canRead)', '/vente/'.$eSale['id']);

		RefusalLib::pour(self::HOUR);

		$this->assertEquals([[self::USER, $eSale['structure']['id'], 'selling\\Sale', self::HOUR, 1]], $this->refusals());

	}

	public function testPourIsReplayedWithoutCountingTwice(): void {

		$this->error('Data access is not allowed: ', '/ferme/'.self::STRUCTURE);

		RefusalLib::pour(self::HOUR);
		RefusalLib::pour(self::HOUR);

		$this->assertEquals([[self::USER, self::STRUCTURE, NULL, self::HOUR, 1]], $this->refusals(), 'rejouée, l\'heure ne compte pas deux fois, même sans module');

		$this->error('Data access is not allowed: ', '/ferme/'.self::STRUCTURE, createdAt: '2026-08-20 04:59:59');

		RefusalLib::pour(self::HOUR);

		$this->assertEquals([[self::USER, self::STRUCTURE, NULL, self::HOUR, 2]], $this->refusals(), 'une ligne arrivée après se compte au passage suivant');

	}

	public function testWatchRecalculatesYesterdayAtSix(): void {

		$this->error('Data access is not allowed: ', '/ferme/'.self::STRUCTURE, createdAt: '2026-08-20 01:10:00');
		$this->error('Data access is not allowed: ', '/ferme/'.self::STRUCTURE, createdAt: '2026-08-21 04:10:00');
		$this->error('Data access is not allowed: ', '/ferme/'.self::STRUCTURE, createdAt: '2026-08-21 05:10:00');

		$this->setClock('2026-08-21 05:05:00');
		RefusalLib::watch();

		$this->assertEquals([[self::USER, self::STRUCTURE, NULL, '2026-08-21 04:00:00', 1]], $this->refusals(), 'les deux dernières heures closes, pas l\'heure en cours');

		$this->setClock('2026-08-21 06:05:00');
		RefusalLib::watch();

		$this->assertEquals(3, count($this->refusals()), 'à 6 h, la veille entière');

	}

	public function testSpreadIsCountedInSummary(): void {

		$structures = AccessEventLib::getThreshold('refusalStructures');

		for($structure = 1; $structure <= $structures; $structure++) {
			$this->error('Data access is not allowed: ', '/ferme/'.(self::STRUCTURE + $structure), createdAt: '2026-08-20 0'.$structure.':10:00');
		}

		for($structure = 1; $structure < $structures; $structure++) {
			$this->error('Data access is not allowed: ', '/ferme/'.(self::STRUCTURE + $structure), user: self::USER_OTHER);
		}

		// Sans structure, ni le lendemain : rien de plus
		$this->error('Data access is not allowed: ', '/vente/1', user: self::USER_OTHER, createdAt: '2026-08-20 05:10:00');
		$this->error('Data access is not allowed: ', '/ferme/'.(self::STRUCTURE + $structures), user: self::USER_OTHER, createdAt: '2026-08-21 00:10:00');

		$this->setClock('2026-08-21 06:05:00');
		RefusalLib::watch();

		$this->assertEquals(1, RefusalLib::countSpread(self::DAY));
		$this->assertEquals(0, RefusalLib::countSpread('2026-08-19'));

		$summary = AccessEventLib::getSummary(self::DAY);
		$message = AccessEventLib::getSummaryMessage(self::DAY, $summary);

		$this->assertEquals(1, $summary['refusals']);
		$this->assertTrue(str_contains($message, '1 compte connecté a reçu des refus sur plusieurs structures.'), $message);
		$this->assertFalse(str_contains($message, (string)self::USER), 'aucun compte dans le résumé');
		$this->assertFalse(str_contains($message, (string)self::STRUCTURE), 'aucune structure dans le résumé');

		SecuritySetting::$thresholds = [];

		$this->assertEquals(0, RefusalLib::countSpread(self::DAY), 'la copie publique, sans seuil, ne compte rien');

	}

	/**
	 * Un texte fixe renommé dans le fichier qui le lève sortirait du relevé sans que rien ne le dise.
	 */
	public function testTextsAreRaisedWhereDeclared(): void {

		foreach(RefusalLib::TEXTS as $text => $file) {
			$this->assertTrue(str_contains(file_get_contents(LIME_DIRECTORY.'/'.$file), 'NotAllowedAction(\''.$text.'\')'), $file.' lève « '.$text.' »');
		}

	}

	public function testClean(): void {

		RefusalLib::create(new Refusal(['user' => new \user\User(['id' => self::USER]), 'structure' => new \structure\Structure(), 'module' => NULL, 'hour' => '2020-01-01 00:00:00', 'count' => 1]));
		RefusalLib::create(new Refusal(['user' => new \user\User(['id' => self::USER]), 'structure' => new \structure\Structure(), 'module' => NULL, 'hour' => '2099-01-01 00:00:00', 'count' => 1]));

		RefusalLib::clean();

		$this->assertEquals(1, Refusal::model()->count());
		$this->assertEquals('2099-01-01 00:00:00', Refusal::model()->select('hour')->get()['hour']);

	}

}
?>
