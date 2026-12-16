<?php
namespace amap;

/**
 * Ce que peut un référent désigné, droit par droit, sur un contrat publié par le producteur et une
 * souscription signée : il lit, inscrit, prépare et publie ce que l'AMAP a préparé ; il pose les
 * absences à tout moment quand le producteur l'a choisi (`Producer.absenceBy`), sinon une fois le
 * délai de prévenance passé ; les règlements, les formules et la résiliation restent au producteur.
 *
 * La fiche du producteur ne l'écrit plus depuis R4 (lecture A, 10/10) : les droits restent pesés ici
 * pour eux-mêmes.
 *
 * Lancement : dev/test package=amap file=ReferentRights
 */
class ReferentRightsTest extends SubscriptionFixtureTest {

	public function testReferentRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Zzrose'.uniqid());

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$this->customer($eStructureAmap, 'Salarié', $this->getUser($this->userEmployee));

		ReferentLib::create(new Referent([
			'producer' => $eContract['producer'],
			'user' => $this->getUser($this->userEmployee)
		]));

		$eProducer = $this->producer($eContract);

		$this->connect($this->userEmployee);
		$this->forgetSeed();

		$eContractRead = ContractLib::getByProducerAndId($eProducer, $eContract['id']);

		$this->assertTrue($eContractRead->canRead(), 'le référent lit les contrats du producteur');

		$this->assertTrue($eContractRead->canEnroll(), 'le référent inscrit un adhérent');

		$this->assertTrue($eContractRead->canPrepare(), 'le référent prépare les contrats du producteur');

		foreach([Contract::AMAP => TRUE, Contract::PRODUCER => FALSE] as $source => $expected) {

			$eContractRead['source'] = $source;

			$this->assertEquals($expected, $eContractRead->canPublish(), 'le référent publie un contrat préparé par l\'AMAP, jamais un contrat préparé par le producteur ('.$source.')');

		}

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		$this->assertFalse($eSubscriptionRead->canUpdatePayment(), 'le référent change le règlement d\'un adhérent');
		$this->assertFalse($eContractRead->canWrite(), 'le référent change les formules du contrat');
		$this->assertFalse($eSubscriptionRead->canCancel(), 'le référent résilie une souscription');

		// Les absences : à tout moment quand le producteur coche le référent, sinon une fois le délai
		// passé. La date pesée est la première du contrat, que le plus long délai du schéma a déjà
		// fermée et que le délai nul laisse ouverte.
		[, $absenceDelayMax] = Contract::model()->getPropertyRange('absenceDelay');

		foreach([
			[[Producer::REFERENT], 0, TRUE],
			[[], 0, FALSE],
			[[], $absenceDelayMax, TRUE]
		] as [$absenceBy, $absenceDelay, $expected]) {

			$this->connect(self::USER);

			$eProducer['absenceBy'] = new \Set($absenceBy);
			Producer::model()->select(['absenceBy'])->update($eProducer);

			$this->tune($eContract, ['absenceDelay' => $absenceDelay]);

			$this->connect($this->userEmployee);
			$this->forgetSeed();

			$eSubscriptionDistribution = SubscriptionDistribution::model()
				->select(SubscriptionDistribution::getSelection())
				->whereSubscription($eSubscription)
				->whereDistribution($this->nth($cDistribution, 0))
				->get();

			$this->assertEquals($expected, $eSubscriptionDistribution->canAbsent(), 'le référent pose une absence autrement que le réglage du producteur et le délai ne le disent ('.json_encode($absenceBy).', délai '.$absenceDelay.')');

		}

	}

}
?>
