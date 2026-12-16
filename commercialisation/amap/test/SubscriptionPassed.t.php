<?php
namespace amap;

/**
 * Le mot d'une date passée sur la fiche d'une souscription (lot L5-passee du 2026-12-08).
 *
 * Ce qui s'y prouve :
 * 1. « Mes distributions » dit « Passée » sur une date passée, le mot des « Distributions passées »
 *    de la carte, et jamais « Livrée » (`SubscriptionUi::getMemberGesture()`) ;
 * 2. le producteur garde la coche du jeton de la même date, sans le mot de l'adhérent.
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit semaines, l'horloge posée au lendemain de
 * la première date.
 *
 * Lancement : dev/test package=amap file=SubscriptionPassed
 */
class SubscriptionPassedTest extends SubscriptionFixtureTest {

	public function testAPassedDateSaysPassedToTheMemberAndKeepsTheProducerCheck(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution);

		$eDistributionPassed = $this->nth($cDistribution, 0);
		$eDistributionUpcoming = $this->nth($cDistribution, 1);
		$deliveryDate = $this->getDeliveryDate($eDistributionPassed);

		$this->setClock(new \DateTimeImmutable($deliveryDate)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		// `subscriptionRecord()` prépare la fiche comme la page de l'adhérent, et pose ses lignes
		// sur la souscription qu'il reçoit.
		$eSubscriptionMember = SubscriptionLib::getById($eSubscription['id']);
		$this->subscriptionRecord($eSubscriptionMember, FALSE);

		$gesture = new \ReflectionMethod(SubscriptionUi::class, 'getMemberGesture');

		$gestures = [];

		foreach($eSubscriptionMember['cSubscriptionDistributionMember'] as $eSubscriptionDistribution) {
			$gestures[$eSubscriptionDistribution['distribution']['id']] = strip_tags($gesture->invoke(NULL, $eSubscriptionDistribution));
		}

		// Texte-contrat demandé par l'arbitre du chantier le 2026-12-08 : l'adhérente lit « Passée »,
		// le mot de la carte, et non « Livrée », que l'écran ne peut pas savoir. Ce test rougit si
		// « Livrée » revient chez l'adhérent.
		$this->assertEquals('Passée', $gestures[$eDistributionPassed['id']] ?? NULL, 'la date passée ne dit pas « Passée » dans « Mes distributions »');
		$this->assertFalse(in_array('Livrée', $gestures, TRUE), '« Livrée » revient dans « Mes distributions »');
		$this->assertTrue(($gestures[$eDistributionUpcoming['id']] ?? NULL) !== 'Passée', 'témoin : la date à venir se dit passée');

		// Le producteur lit la même date à la coche de son jeton, que le lot ne touche pas.
		$this->connect($this->userProducer);

		$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE);

		$time = strtotime($deliveryDate);

		$this->assertTrue(str_contains($html, \main\DesignUi::getDateLabel((int)date('N', $time), (int)date('j', $time), 'check2')), 'le jeton du producteur perd la coche de la date passée');
		$this->assertFalse(str_contains(strip_tags($html), 'Passée'), 'le mot de l\'adhérent passe sur la fiche du producteur');

	}

}
?>
