<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Reconnaître un foyer à son adresse électronique, dans une structure.
 *
 * `CustomerLib::getByEmailAndStructure()` est le seul chemin qui rattache une saisie publique à une
 * fiche existante : ce qu'il rend décide si un formulaire crée un client de plus ou retrouve celui
 * qui est déjà là, et le compteur de capacité d'une AMAP compte ce que cette méthode a reconnu.
 *
 * Ce qui s'y prouve, et que la donnée réelle ne couvre pas d'elle même :
 *
 * 1. `(structure, email)` n'est qu'un INDEX (`selling.yml:62-65`), donc plusieurs fiches d'une même
 *    structure peuvent porter la même adresse, et il faut en désigner une ;
 * 2. une fusion laisse son adresse à la fiche absorbée (`CustomerMergeLib::merge()`), qui reste en
 *    base avec `mergedTo` : la reconnaissance doit l'ignorer, sans quoi elle rend une fiche que tous
 *    les comptages écartent. Le cas est monté avec l'absorbée **plus ancienne** que la conservée,
 *    parce que c'est le seul sens où le tri par ancienneté ne masque pas l'oubli de la borne ;
 * 3. la lecture est bornée par la structure, une adresse étant partagée entre structures.
 *
 * Tout se joue en transaction annulée par tearDown(), la base de dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CustomerByEmail
 */
class CustomerByEmailTest extends \Test {

	use \structure\StructureConnectionFixture;

	/**
	 * La structure de référence, F1 du décor, dont ce fichier n'exige que d'exister et de porter un
	 * pays légal : toutes les fiches sont montées ici et annulées avec la transaction.
	 */
	const STRUCTURE = \structure\FixtureLib::F1;

	/** La seconde structure du décor, qui éprouve la borne : une adresse se partage entre structures. */
	const STRUCTURE_OTHER = \structure\FixtureLib::F2;

	protected \structure\Structure $eStructure;
	protected \structure\Structure $eStructureOther;

	/** Ce qui manque au décor, gardé plutôt que levé : voir `assertStructures()`. */
	protected ?string $missing = NULL;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$this->eStructureOther = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE_OTHER)
			->get();

		if($this->eStructure->empty()) {
			$this->missing = 'la structure de référence #'.self::STRUCTURE.' est introuvable : sème le décor par structure/configure/fixtureAi write=1, aucune méthode de ce fichier ne peut être jouée';
		} else if($this->eStructureOther->empty()) {
			$this->missing = 'la seconde structure #'.self::STRUCTURE_OTHER.' est introuvable : sème le décor par structure/configure/fixtureAi write=1, la borne de structure ne peut pas être éprouvée';
		}

	}

	/**
	 * Le décor manquant se rend en échec nommé, méthode par méthode.
	 *
	 * Une exception levée dans `init()` interrompt le fichier avant sa première ligne `Passed`, et ce
	 * qui compte les échecs lit alors un fichier muet comme un fichier vert.
	 */
	protected function assertStructures(): bool {

		if($this->missing !== NULL) {
			return $this->assertFail($this->missing);
		}

		return TRUE;

	}

	public function setUp(): void {

		Customer::model()->beginTransaction();

		if($this->eStructure->empty()) {
			return;
		}

		$this->openStructure($this->eStructure);

	}

	public function tearDown(): void {
		Customer::model()->rollBack();
	}

	protected function createCustomer(string $email, \structure\Structure $eStructure = new \structure\Structure()): Customer {

		if($eStructure->empty()) {
			$eStructure = $this->eStructure;
		}

		$e = new Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$e->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => Customer::PRIVATE,
			'firstName' => 'Adhesion',
			'lastName' => 'Test'.uniqid(),
			'email' => $email,
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('fiche de décor refusée : '.json_encode($fw->get())));

		// L'adresse vide se pose après le build, qui rend NULL une propriété nullable reçue vide : la
		// fiche à adresse vide est justement ce que le produit ne sait pas fabriquer, et c'est elle qui
		// prouve que la garde de `getByEmailAndStructure()` sait trouver.
		if($email === '') {
			$e['email'] = '';
		}

		return $this->inStructure($eStructure, function() use($e) {

			CustomerLib::create($e);

			return Customer::model()
				->select(CustomerMergeLib::getSelection())
				->whereId($e['id'])
				->get();

		});

	}

	public function testUnknownEmailReturnsEmptyElement(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$eCustomer = CustomerLib::getByEmailAndStructure('inconnu-'.uniqid().'@exemple.fr', $this->eStructure);

		$this->assertTrue($eCustomer instanceof Customer, 'un élément vide, jamais NULL');
		$this->assertTrue($eCustomer->empty());

	}

	/**
	 * L'adresse vide ne reconnaît personne, **et la fiche à adresse vide existe pour le prouver**.
	 *
	 * Sans elle, l'assertion resterait verte si la garde disparaissait : aucune ligne du dépôt ne
	 * porte une adresse vide, donc la requête ne trouverait rien et rendrait le même élément vide.
	 * Le test ne saurait alors pas échouer.
	 */
	public function testEmptyEmailReturnsEmptyElement(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$eCustomerEmpty = $this->createCustomer('');

		$this->assertEquals('', $eCustomerEmpty['email'], 'le décor porte bien une fiche à adresse vide');

		$eCustomer = CustomerLib::getByEmailAndStructure('', $this->eStructure);

		$this->assertTrue($eCustomer->empty(), 'une adresse vide ne reconnaît personne, pas même la fiche qui en porte une');

	}

	/**
	 * La borne de structure, dans les deux sens.
	 *
	 * Une adresse partagée entre deux structures est le cas ordinaire, un foyer pouvant commander
	 * chez plusieurs producteurs : chacune doit rendre **sa** fiche, et une structure qui n'en porte
	 * aucune ne doit rien rendre.
	 */
	public function testEmailIsBoundedByStructure(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$email = 'borne-'.uniqid().'@exemple.fr';

		$eCustomer = $this->createCustomer($email);
		$eCustomerOther = $this->createCustomer($email, $this->eStructureOther);

		$this->assertTrue($eCustomer->is($eCustomerOther) === FALSE);

		$this->assertEquals($eCustomer['id'], CustomerLib::getByEmailAndStructure($email, $this->eStructure)['id'], 'la structure qui a la fiche reçoit la sienne');
		$this->inStructure($this->eStructureOther, function() use($email, $eCustomerOther) {

			$this->assertEquals($eCustomerOther['id'], CustomerLib::getByEmailAndStructure($email, $this->eStructureOther)['id'], 'l\'autre structure reçoit la sienne, jamais celle de la première');

			$this->assertTrue(CustomerLib::getByEmailAndStructure('inconnue-'.uniqid().'@exemple.fr', $this->eStructureOther)->empty(), 'et une structure sans fiche sur cette adresse ne reconnaît rien');

		});

	}

	/** Deux fiches vivantes sur la même adresse : l'ancienneté départage, et elle seule. */
	public function testOldestWinsWhenTwoFichesShareTheEmail(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$email = 'double-'.uniqid().'@exemple.fr';

		$eCustomerFirst = $this->createCustomer($email);
		$eCustomerSecond = $this->createCustomer($email);

		$this->assertTrue($eCustomerFirst['id'] < $eCustomerSecond['id']);

		$this->assertEquals($eCustomerFirst['id'], CustomerLib::getByEmailAndStructure($email, $this->eStructure)['id'], 'la plus ancienne des deux est rendue');

	}

	/**
	 * La fiche absorbée est écartée, alors même qu'elle est la plus ancienne.
	 *
	 * Le sens de la fusion n'est pas un détail du décor : c'est la seule disposition où retirer
	 * `whereMergedTo(NULL)` change le résultat, le tri par ancienneté rendant sinon la bonne fiche
	 * pour une mauvaise raison.
	 */
	public function testMergedFicheIsNeverRecognized(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$email = 'fusion-'.uniqid().'@exemple.fr';

		$eCustomerMerged = $this->createCustomer($email);
		$eCustomerKept = $this->createCustomer($email);

		$this->assertTrue($eCustomerMerged['id'] < $eCustomerKept['id'], 'l\'absorbée est la plus ancienne des deux');

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$eCustomerAbsorbed = Customer::model()
			->select(['id', 'email', 'status', 'mergedTo'])
			->whereId($eCustomerMerged['id'])
			->get();

		$this->assertEquals($email, $eCustomerAbsorbed['email'], 'la fusion laisse son adresse à l\'absorbée');
		$this->assertEquals(Customer::INACTIVE, $eCustomerAbsorbed['status']);
		$this->assertEquals($eCustomerKept['id'], $eCustomerAbsorbed['mergedTo']['id']);

		$this->assertEquals($eCustomerKept['id'], CustomerLib::getByEmailAndStructure($email, $this->eStructure)['id'], 'la conservée est reconnue, jamais l\'absorbée');

	}

	/**
	 * Le revers, qui se dit plutôt que de se découvrir : une adresse qui ne vit plus que sur une
	 * fiche absorbée n'est plus reconnue du tout, et le foyer qui la saisit repart pour une fiche
	 * neuve que la fusion suivante rattachera.
	 */
	public function testEmailLivingOnlyOnAMergedFicheIsNotRecognized(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$email = 'perdue-'.uniqid().'@exemple.fr';

		$eCustomerMerged = $this->createCustomer($email);
		$eCustomerKept = $this->createCustomer('gardee-'.uniqid().'@exemple.fr');

		CustomerMergeLib::merge($eCustomerKept, $eCustomerMerged);

		$this->assertTrue(CustomerLib::getByEmailAndStructure($email, $this->eStructure)->empty());

	}

}
?>
