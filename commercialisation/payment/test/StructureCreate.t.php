<?php
namespace payment;

/**
 * Ce que le code fermé pose sur une structure neuve en répondant à l'événement `createStructure` :
 * les moyens de paiement par défaut pour toute structure, la configuration AMAP pour une AMAP seule.
 * La version publique, qui n'a pas ces packages, se mesure par `banc.py creation`.
 *
 * `StructureLib::create()` émet un `CREATE DATABASE`, qui valide toute transaction ouverte : la
 * création complète ne se joue pas ici. La ferme école, qui émet le même événement sans créer de
 * base, porte les moyens de paiement, et l'observateur d'amap se joue sur une AMAP insérée dans la
 * transaction.
 *
 * Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=payment file=StructureCreate
 */
class StructureCreateTest extends \dev\TransactionTest {

	protected \structure\Structure $eStructure;

	private \user\User $eUserInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F1)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure du décor #'.\structure\FixtureLib::F1.' introuvable');
		}

	}

	protected function getTransactionModel(): \ModuleModel {
		return Method::model();
	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testObservers(): void {

		$packages = \Package::getObservers()['lib']['structure']['createStructure'] ?? [];

		$this->assertTrue(in_array('payment', $packages), 'payment répond à createStructure');
		$this->assertTrue(in_array('amap', $packages), 'amap répond à createStructure');

	}

	/**
	 * L'identifiant est le suivant du plus grand : un identifiant plus haut ferait sauter
	 * l'auto-incrément, que l'annulation ne redescend pas.
	 */
	public function testMethodsDuplicated(): void {

		$methods = Method::model()
			->whereStructure(NULL)
			->count();

		$this->assertTrue($methods > 0, 'la base porte des moyens de paiement modèles');

		$structureSchool = (int)\structure\Structure::model()->getValue(new \Sql('MAX(id)')) + 1;

		$created = \structure\SchoolLib::createSchool($structureSchool, [
			'name' => 'zzTest création paiement',
			'source' => $this->eStructure['id'],
		]);

		if($this->assertTrue($created, 'la ferme école est créée') === FALSE) {
			return;
		}

		$this->assertEquals($methods, Method::model()
			->whereStructure($structureSchool)
			->count(), 'les moyens de paiement modèles copiés');

		$this->assertFalse(\amap\Configuration::model()
			->whereAmap($structureSchool)
			->exists(), 'une ferme ne reçoit pas de configuration AMAP');

	}

	public function testAmapConfiguration(): void {

		$eStructureAmap = new \structure\Structure([
			'type' => \structure\Structure::AMAP,
			'name' => 'zzTest création paiement AMAP',
			'legalEmail' => $this->eStructure['legalEmail'],
			'legalCountry' => $this->eStructure['legalCountry'],
		]);

		// La boutique que l'AMAP reçoit avec sa configuration porte son auteur
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.f1.admin@example.org')
			->get());

		// Le décor d'un test : build() vérifierait la saisie d'un formulaire de création, que cette
		// ligne ne porte pas, et create() émettrait le CREATE DATABASE qui validerait la transaction.
		\structure\Structure::model()->insert($eStructureAmap);

		// Ses fonctionnalités, que create() pose avant l'événement et que la boutique lit
		\structure\FeatureLib::createForStructure($eStructureAmap);

		\amap\StructureObserverLib::createStructure($eStructureAmap);

		$eConfiguration = \amap\Configuration::model()
			->select([
				'membershipProduct' => ['vat']
			])
			->whereAmap($eStructureAmap)
			->get();

		if($this->assertTrue($eConfiguration->notEmpty(), 'une AMAP reçoit sa configuration') === FALSE) {
			return;
		}

		$this->assertEquals(\product\ProductSetting::getStartVat($eStructureAmap), $eConfiguration['membershipProduct']['vat'], 'la cotisation prend la TVA que la configuration des ventes recevra');

	}

}
?>
