<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';
require_once __DIR__.'/ShareFixture.php';

/**
 * Test bout-en-bout de l'API publique shop\Share (commercialisation/shop/api/Share_0_1beta.a.php),
 * les participations à une boutique collective.
 *
 * Ce que ce test vérifie surtout : le jeu de propriétés modifiables dépend de qui appelle. La
 * structure de référence participe à une boutique tenue par une autre : elle choisit son moyen de
 * paiement, pas le libellé sous lequel l'animateur la présente.
 *
 * Lancement : dev/test package=shop file=ShareApi
 */
class ShareApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;
	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new ShareModel();
	}

	/**
	 * La participation de la structure de référence à une boutique collective que la seconde structure
	 * du décor anime, et où elle participe aussi. Boutique et participations vivent dans la base
	 * commune, posées dans la transaction du test.
	 */
	private function getOwnShare(): Share {

		// `createdBy` se date de l'utilisateur en ligne, que la colonne exige
		\user\ConnectionLib::setOnline($this->getAdmin());

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$eShop = new Shop([
			'name' => 'Boutique collective de test',
			'fqn' => 'test-api-share-'.uniqid(),
			'structure' => $eStructureOther,
			'type' => Shop::PRIVATE,
			'shared' => TRUE,
			'hasPoint' => FALSE
		]);

		// La boutique et la participation de l'animateur sont des lignes de la seconde structure, qui les écrit
		$this->inStructure($eStructureOther, function() use($eShop, $eStructureOther) {

			// Sans build() : il jugerait l'adresse (fqn), le paiement et le partage que règle le gérant ; le test fixe des valeurs uniques et valides, et éprouve ce qu'on fait de la boutique, pas sa saisie
			ShopLib::create($eShop);

			ShopLib::joinShared($eShop, $eStructureOther);

		});

		$this->joinAsProducer($eShop, $this->eStructure);

		// La boutique est une ligne de l'autre structure : la participation la porte par son seul identifiant
		return Share::model()
			->select(Share::model()->getProperties() + ['structure' => ['name']])
			->whereStructure($this->eStructure)
			->whereShop($eShop)
			->get();

	}

	public function testRead(): void {

		$eShare = $this->getOwnShare();
		$this->assertTrue($eShare->notEmpty(), 'la structure de référence ne participe à aucune boutique');

		$response = $this->callApi('GET', 'shopShare/{id}', get: ['id' => $eShare['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eShare['id'], $response['body']['id']);
		$this->assertEquals($eShare['structure']['name'], $response['body']['structureName'] ?? NULL, 'la participation dit le nom du producteur, que la boutique affiche');
		$this->assertTrue(array_key_exists('paymentMethod', $response['body']), 'le producteur lit son moyen de paiement');

	}

	/**
	 * Le moyen de paiement ne regarde que le producteur : l'animateur lit la participation sans lui,
	 * sur shopShare/{id} comme sur shop/{id}/sharesList, où $data->e est la boutique et non la
	 * participation. La structure de référence anime ici la boutique que la seconde a rejointe.
	 */
	public function testPaymentMethodIsHiddenFromOwner(): void {

		\user\ConnectionLib::setOnline($this->getAdmin());

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$eShop = new Shop([
			'name' => 'Boutique collective animée',
			'fqn' => 'test-api-share-owner-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => TRUE,
			'hasPoint' => FALSE
		]);

		// Sans build() : comme getOwnShare(), le test fixe une boutique valide et éprouve la lecture de ses participations
		ShopLib::create($eShop);

		// La participation de la seconde structure est une ligne à elle, qui l'écrit et la relit
		$eShareOther = $this->inStructure($eStructureOther, function() use($eShop, $eStructureOther) {

			$this->joinAsProducer($eShop, $eStructureOther);

			return Share::model()
				->select('id')
				->whereShop($eShop)
				->whereStructure($eStructureOther)
				->get();

		});

		if($this->assertDecorPresent($eShareOther->notEmpty(), 'la participation de la seconde structure à la boutique animée') === FALSE) {
			return;
		}

		$response = $this->callApi('GET', 'shopShare/{id}', get: ['id' => $eShareOther['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertFalse(array_key_exists('paymentMethod', $response['body']), 'shopShare/{id} de l\'animateur');
		$this->assertTrue(array_key_exists('label', $response['body']), 'l\'animateur lit le libellé qu\'il fixe');

		$response = $this->callApi('GET', 'shop/{id}/sharesList', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eShareOther['id']], array_column($response['body']['list'], 'id'), 'sharesList rend la participation');
		$this->assertFalse(array_key_exists('paymentMethod', $response['body']['list'][0]), 'sharesList de l\'animateur');

	}

	/** La participation d'un autre producteur, sur une boutique que l'on n'anime pas, est hors de portée. */
	public function testReadForeignShare(): void {

		$eShare = $this->getOwnShare();

		// La participation de l'animateur se lit sous sa structure
		$eShareOther = $this->inStructure(\structure\StructureLib::getById(\structure\FixtureLib::F2), fn() => Share::model()
			->select('id')
			->whereShop($eShare['shop'])
			->whereStructure('!=', $this->eStructure)
			->get());

		$this->assertTrue($eShareOther->notEmpty());

		$response = $this->callApi('GET', 'shopShare/{id}', get: ['id' => $eShareOther['id']]);

		$this->assertEquals(404, $response['status']);

	}

	/** Le producteur choisit le moyen de paiement qui lui revient sur l'étal commun. */
	public function testUpdatePaymentMethod(): void {

		$eShare = $this->getOwnShare();

		$eMethod = \payment\MethodLib::getDefaultForShop($this->eStructure)->first();

		$this->assertTrue($eMethod !== NULL);

		$response = $this->callApi('PUT', 'shopShare/{id}', [
			'paymentMethod' => $eMethod['id']
		], get: ['id' => $eShare['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eMethod['id'], $response['body']['paymentMethod']);

	}

	/** Le libellé appartient à l'animateur : un participant ne se le voit pas proposer. */
	public function testUpdateLabelIsRefused(): void {

		$eShare = $this->getOwnShare();

		$response = $this->callApi('PUT', 'shopShare/{id}', [
			'properties' => ['label'],
			'label' => 'Libellé choisi par le producteur'
		], get: ['id' => $eShare['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('property_not_allowed', $response['body'][0]['code']);

	}

}
?>
