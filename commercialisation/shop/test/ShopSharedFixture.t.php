<?php
namespace shop;

require_once __DIR__.'/ShareFixture.php';

/**
 * Le décor d'une boutique collective (`ShopRhythm`, `SharePositions`) : deux structures productrices
 * et leurs utilisateurs fictifs.
 *
 * Le décor d'une méthode vit dans sa transaction. Ces structures ne le peuvent pas : `StructureLib::create()`
 * émet un `CREATE DATABASE`, qui valide la transaction ouverte, et `rollBack()` annule tout sans savepoint.
 * Elles se sèment donc dans init(), retrouvées par leur nom, créées si elles manquent, sur le modèle de
 * `base/structure/test/CommunityFixture.t.php`.
 */
abstract class ShopSharedFixtureTest extends ShopPageFixtureTest {

	use ShareFixture;

	const NAME_PRODUCER_A = 'zzTest producteur collective A';
	const NAME_PRODUCER_B = 'zzTest producteur collective B';

	/** Un domaine réservé, où rien n'est jamais délivré. */
	const EMAIL_PRODUCER_A = 'zztest.producteur.collective.a@example.org';
	const EMAIL_PRODUCER_B = 'zztest.producteur.collective.b@example.org';

	protected \structure\Structure $eStructureA;
	protected \structure\Structure $eStructureB;
	protected \user\User $eUserA;
	protected \user\User $eUserB;

	/** La raison du refus, quand le semis n'a pas pu aller au bout */
	private ?string $seedFailure = NULL;

	public function init(): void {

		parent::init();

		// Une exception sortie de init() interrompt le fichier sans bilan : le refus se garde et chaque
		// méthode collective le rend en échec nommé.
		try {
			$this->seed();
		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetConnection();

	}

	protected function createSharedShop(): Shop {

		$eShop = $this->createShop(TRUE);

		$this->joinAsProducer($eShop, $this->eStructureA);
		$this->joinAsProducer($eShop, $this->eStructureB);

		return $eShop;

	}

	protected function assertSeed(): bool {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis des producteurs refusé : '.$this->seedFailure);
			return FALSE;
		}

		return TRUE;

	}

	private function seed(): void {

		$this->eUserA = $this->seedUser(self::EMAIL_PRODUCER_A, 'A');
		$this->eUserB = $this->seedUser(self::EMAIL_PRODUCER_B, 'B');

		$this->eStructureA = $this->seedStructure(self::NAME_PRODUCER_A, $this->eUserA);
		$this->eStructureB = $this->seedStructure(self::NAME_PRODUCER_B, $this->eUserB);

	}

	/** Retrouvé par son adresse, que la contrainte d'unicité de `user.email` rend sûre. */
	private function seedUser(string $email, string $letter): \user\User {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		if($eUser->notEmpty()) {
			return $eUser;
		}

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Producteur '.$letter,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du producteur fictif refusée : '.json_encode($fw->get())));

		return \user\UserLib::getById($eUser['id'], \user\User::getSelection());

	}

	/** Retrouvée par son nom : son identifiant change à chaque base neuve. */
	private function seedStructure(string $name, \user\User $eUserOwner): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereName($name)
			->get();

		if($eStructure->empty()) {

			$eStructure = new \structure\Structure(['type' => \structure\Structure::PRODUCER, 'owner' => $eUserOwner]);

			$fw = new \FailWatch();

			$eStructure->build(\structure\StructureLib::getPropertiesCreate()($eStructure), [
				'name' => $name,
				'isLegal' => 0,
				'legalEmail' => 'zztest+'.uniqid().'@example.org',
				'legalCountry' => 75,
				'startedAt' => date('Y'),
				'organic' => \structure\Structure::NO,
				'qualities' => [],
				'producerType' => \structure\Structure::REAL
			], new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.$name.' » refusée : '.json_encode($fw->get())));

			\structure\StructureLib::create($eStructure);

			$eStructure = \structure\Structure::model()
				->select(\structure\Structure::getSelection())
				->whereId($eStructure['id'])
				->get();

		}

		return $eStructure;

	}

}
?>
