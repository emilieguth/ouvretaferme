<?php
namespace plant;

/**
 * L'ajout d'une ligne au prévisionnel, sur le modèle du panneau d'une ligne : la page prépare une prévision vide, le
 * formulaire poste les champs que `doCreate` construit, sous le nom de leur propriété, et la part des professionnels
 * est le complément de celle des particuliers, seule postée. Une ligne retirée qu'on ajoute de nouveau avec son seul
 * volume ne reprend pas ses anciens prix.
 *
 * Les routes se jouent sur la structure du décor (F1), dans la transaction du test.
 *
 * Lancement : dev/test package=plant file=ForecastCreate
 */
class ForecastCreateTest extends \series\SeriesFixtureTest {

	private function getForecast(Plant $ePlant, string $unit): Forecast {

		return Forecast::model()
			->select(['id', 'quantity', 'privatePrice', 'privatePart', 'proPrice', 'proPart', 'hidden'])
			->whereStructure($this->eStructure)
			->whereSeason($this->getSeason())
			->wherePlant($ePlant)
			->whereUnit($unit)
			->get();

	}

	/**
	 * Ce que le formulaire de l'ajout poste, sans la part des professionnels qu'il ne porte pas.
	 */
	private function getPost(Plant $ePlant, array $values = []): array {

		return $values + [
			'season' => (string)$this->getSeason(),
			'plant' => (string)$ePlant['id'],
			'unit' => Forecast::KG,
			'quantity' => '',
			'privatePrice' => '',
			'proPrice' => '',
			'privatePart' => '100',
		];

	}

	/**
	 * La page prépare une prévision vide, aux parts que la base poserait, ses ventes nulles et le taux de TVA que ses
	 * ventes retirent du prix aux particuliers chez une structure redevable.
	 */
	public function testCreatePrepares(): void {

		foreach([FALSE, TRUE] as $hasVat) {

			$this->setHasVat($hasVat);

			$action = $this->run('create', 'GET', ['season' => (string)$this->getSeason()], $this->getAdmin());

			if($this->assertTrue($action instanceof \ViewAction, 'l\'ajout s\'ouvre') === FALSE) {
				return;
			}

			$eForecast = $this->getData($action)->e;

			$this->assertEquals(
				[Forecast::KG, NULL, NULL, 100, NULL, 0, 0.0],
				[$eForecast['unit'], $eForecast['quantity'], $eForecast['privatePrice'], $eForecast['privatePart'], $eForecast['proPrice'], $eForecast['proPart'], $eForecast['salesForecast']],
				'la prévision est vide, au kg, toute aux particuliers'
			);

			$this->assertEquals($hasVat, $eForecast['privateVatRate'] > 0, $hasVat ? 'redevable, le taux retiré des ventes aux particuliers est posé' : 'sans TVA, aucun taux n\'est retiré');

		}

	}

	/**
	 * Le formulaire poste chaque champ sous le nom de sa propriété, celui que `doCreate` construit, et non sous le nom
	 * indexé du panneau d'une ligne, que `build()` ne lirait pas.
	 */
	public function testCreateFormNames(): void {

		$action = $this->run('create', 'GET', ['season' => (string)$this->getSeason()], $this->getAdmin());

		if($this->assertTrue($action instanceof \ViewAction, 'l\'ajout s\'ouvre') === FALSE) {
			return;
		}

		$panel = new ForecastUi()->create($this->getData($action)->e);

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?><body>'.$panel->dialogOpen.$panel->body.$panel->footer.$panel->dialogClose.'</body>');

		// L'espèce se poste sous le nom que son autocomplétion donne au champ caché du choix (`FormUi::autocomplete()`),
		// et le libellé saisi n'est pas posté sous un nom de propriété
		$xpath = new \DOMXPath($document);
		$names = [];

		foreach($xpath->query('//form//*[@name]') as $node) {
			$names[] = $node->getAttribute('name');
		}

		foreach($xpath->query('//form//*[@data-autocomplete-field]') as $node) {
			$names[] = $node->getAttribute('data-autocomplete-field');
		}

		$names = array_values(array_unique(array_filter($names, fn(string $name) => str_ends_with($name, '-label') === FALSE)));
		sort($names);

		$this->assertEquals(
			['plant', 'privatePart', 'privatePrice', 'proPrice', 'quantity', 'season', 'structure', 'unit'],
			$names,
			'le formulaire poste l\'espèce, l\'unité, le volume, les deux prix et la part des particuliers, chacun sous son nom'
		);

		$this->assertEquals('/plant/forecast:doCreate', $xpath->query('//form')->item(0)?->getAttribute('data-ajax-form'), 'et l\'envoie à doCreate');

	}

	/**
	 * Ce que le formulaire poste crée la ligne : le volume, les prix écrits à la française et la part des particuliers,
	 * celle des professionnels en complément.
	 */
	public function testDoCreate(): void {

		$ePlant = $this->createPlant();

		$action = $this->run('doCreate', 'POST', $this->getPost($ePlant, [
			'quantity' => '200',
			'privatePrice' => '3,50',
			'proPrice' => '2',
			'privatePart' => '30',
		]), $this->getAdmin());

		$this->assertTrue($action instanceof \ReloadAction, 'la ligne est ajoutée');

		$eForecast = $this->getForecast($ePlant, Forecast::KG);

		$this->assertEquals(
			[200, 3.5, 2.0, 30, 70],
			[$eForecast['quantity'], $eForecast['privatePrice'], $eForecast['proPrice'], $eForecast['privatePart'], $eForecast['proPart']],
			'avec le volume, les prix et la répartition postés, les professionnels en complément'
		);

	}

	/**
	 * Un ajout sans valeur crée la ligne vide, toute aux particuliers.
	 */
	public function testDoCreateEmpty(): void {

		$ePlant = $this->createPlant();

		$action = $this->run('doCreate', 'POST', $this->getPost($ePlant, ['unit' => Forecast::BUNCH]), $this->getAdmin());

		$this->assertTrue($action instanceof \ReloadAction, 'la ligne vide est ajoutée');

		$eForecast = $this->getForecast($ePlant, Forecast::BUNCH);

		$this->assertEquals(
			[NULL, NULL, NULL, 100, 0],
			[$eForecast['quantity'], $eForecast['privatePrice'], $eForecast['proPrice'], $eForecast['privatePart'], $eForecast['proPart']],
			'dans l\'unité cochée, sans volume ni prix'
		);

	}

	/**
	 * Une ligne retirée, ajoutée de nouveau avec son seul volume, prend les champs du formulaire et ne garde pas ses
	 * anciens prix (décidé le 2026-12-02).
	 */
	public function testDoCreateHiddenWithVolume(): void {

		$ePlant = $this->createPlant();

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $ePlant,
			'unit' => Forecast::KG,
			'quantity' => 100,
			'privatePrice' => 2.0,
			'privatePart' => 60,
			'proPrice' => 1.5,
			'proPart' => 40,
			'hidden' => TRUE,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une ligne retirée, dont il veut exactement les valeurs
		Forecast::model()->insert($eForecast);

		$action = $this->run('doCreate', 'POST', $this->getPost($ePlant, ['quantity' => '40']), $this->getAdmin());

		$this->assertTrue($action instanceof \ReloadAction, 'la ligne retirée est remise');

		$eForecastAfter = $this->getForecast($ePlant, Forecast::KG);

		$this->assertTrue($eForecastAfter->is($eForecast) and $eForecastAfter['hidden'] === FALSE, 'sans créer de ligne');
		$this->assertEquals(
			[40, NULL, NULL, 100, 0],
			[$eForecastAfter['quantity'], $eForecastAfter['privatePrice'], $eForecastAfter['proPrice'], $eForecastAfter['privatePart'], $eForecastAfter['proPart']],
			'avec le volume saisi, sans ses anciens prix ni son ancienne répartition'
		);

	}

	/**
	 * Un membre qui ne gère pas la structure n'ajoute rien.
	 */
	public function testDoCreateRefused(): void {

		$eUser = \user\User::model()->select(\user\User::getSelection())->whereEmail('decor.f1.observateur@example.org')->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'l\'observateur de F1') === FALSE) {
			return;
		}

		$ePlant = $this->createPlant();

		$action = $this->run('doCreate', 'POST', $this->getPost($ePlant, ['quantity' => '10']), $eUser);

		$this->assertFalse($action instanceof \ReloadAction, 'l\'observateur n\'ajoute pas de ligne');
		$this->assertTrue($this->getForecast($ePlant, Forecast::KG)->empty(), 'et aucune ligne n\'est écrite');

	}

	private function getData(\Action $action): \stdClass {

		return new \ReflectionProperty($action, 'data')->getValue($action);

	}

	private function run(string $page, string $method, array $input, \user\User $eUser): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];

		$input = ['structure' => (string)$this->eStructure['id']] + $input;

		if($method === 'GET') {
			$_GET = $input;
		} else {
			$_POST = $input;
		}

		$_REQUEST = $input;

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute([['plant/forecast', $page, [], NULL]], $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$requestMethod->setValue(NULL, $requestMethodBefore);
			\user\ConnectionLib::setOnline($this->getMember());
			\structure\MemberLib::clearCache();
			\dev\ErrorPhpLib::resetHiddenParameters();
		}

		throw new \Exception('plant/forecast:'.$page.' n\'a levé aucune action');

	}

}
?>
