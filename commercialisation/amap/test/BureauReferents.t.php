<?php
namespace amap;

/**
 * Les référents comptés sous la liste du bureau (chantier AMAP, bureau-et-referents D).
 *
 * Ce qui s'y prouve, sur la donnée que la page prépare :
 * 1. une personne qui suit deux producteurs compte pour un référent, un producteur suivi par deux
 *    personnes pour un producteur suivi, et un producteur sans personne pour un sans référent ;
 * 2. un producteur archivé sort des trois comptes, même quand ses référents restent désignés, comme
 *    sur la page « Référents » ;
 * 3. une AMAP sans producteur actif et une structure qui n'est pas une AMAP ne comptent rien, et le
 *    bloc n'apparait pas.
 *
 * La forme du bloc, aux deux largeurs, se juge dans Chrome.
 *
 * Décor : l'AMAP de `AmapFixtureTest`, qu'aucun producteur actif ne rejoint hors d'une méthode, et
 * deux de ses structures de producteurs. Le référent est le salarié du décor, adhérent de l'AMAP avec
 * son compte ; la co-référente est un compte fictif que ce fichier crée dans la transaction.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=amap file=BureauReferents
 */
class BureauReferentsTest extends SubscriptionFixtureTest {

	const EMAIL_OTHER = 'zztest.bureau.referents@example.org';

	public function testCountsFollowTheActiveProducers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		if($this->assertDecorPresent(\structure\StructureLib::getAmapReferentCounts($eStructureAmap) === [], 'l\'AMAP du décor n\'a aucun producteur actif hors de la méthode') === FALSE) {
			return;
		}

		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		$eUserEmployee = $this->getUser($this->userEmployee);
		$this->customer($eStructureAmap, 'Référent', $eUserEmployee);

		$eUserOther = $this->createUser(self::EMAIL_OTHER);
		$this->customer($eStructureAmap, 'Co-référente', $eUserOther);

		$this->designate($eProducerFirst, $eUserEmployee);
		$this->designate($eProducerFirst, $eUserOther);

		$this->assertEquals(
			['referents' => 2, 'followed' => 1, 'orphans' => 1],
			\structure\StructureLib::getAmapReferentCounts($eStructureAmap),
			'un producteur suivi par deux personnes ne compte pas pour un, ou le second pour un sans référent'
		);

		$this->designate($eProducerSecond, $eUserEmployee);

		$this->assertEquals(
			['referents' => 2, 'followed' => 2, 'orphans' => 0],
			\structure\StructureLib::getAmapReferentCounts($eStructureAmap),
			'une personne qui suit deux producteurs ne compte pas pour un référent'
		);

		$data = $this->viewData('ferme/'.$this->amap.'/equipe', ['id' => $this->amap]);

		$this->assertEquals(['referents' => 2, 'followed' => 2, 'orphans' => 0], $data->referents, 'la page du bureau ne prépare pas les comptes');

		// Le seul changement d'état d'`archive()`, sans ce qui l'entoure : elle ouvre la base de l'AMAP,
		// dont une migration validerait la transaction de la méthode. Les référents restent désignés.
		$eProducerSecond['status'] = Producer::ARCHIVED;
		ProducerLib::update($eProducerSecond, ['status']);

		$this->assertEquals(
			['referents' => 2, 'followed' => 1, 'orphans' => 0],
			\structure\StructureLib::getAmapReferentCounts($eStructureAmap),
			'le producteur archivé compte encore'
		);

	}

	public function testNothingIsCountedWithoutActiveProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$data = $this->viewData('ferme/'.$this->amap.'/equipe', ['id' => $this->amap]);

		if($this->assertDecorPresent($data->eStructure->isAmap(), 'la structure du décor n\'est pas une AMAP') === FALSE) {
			return;
		}

		$this->assertEquals([], $data->referents, 'une AMAP sans producteur actif compte des référents');

		$this->assertEquals([], \structure\StructureLib::getAmapReferentCounts($this->getStructure($this->structureFirst)), 'une ferme compte des référents');

	}

	/** Un compte fictif, construit à la main comme dans `ReferentFollowedTest::createUser()`. */
	private function createUser(string $email): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Co-référente',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte '.$email.' : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

	/** La désignation par le panneau du bureau, `build()` compris. */
	private function designate(Producer $eProducer, \user\User $eUser): Referent {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), ['user' => $eUser['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

		ReferentLib::create($eReferent);

		return $eReferent;

	}

}
?>
