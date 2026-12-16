<?php
namespace amap;

/**
 * R5 : la fiche d'une souscription chez le producteur (piste `fiche-a`).
 *
 * Ce qui s'y prouve, sur ce que la route du producteur prépare :
 * 1. le nom de l'adhérent, en titre, mène à sa fiche client ;
 * 2. la roue mène au document en PDF, au changement de formule, de règlement et de second adhérent,
 *    et à la résiliation, chacun gardé par son `assert*` : pas de PDF ni de résiliation sur un
 *    brouillon, pas de suppression sur une signée ;
 * 3. un brouillon se signe depuis l'en-tête ;
 * 4. un maximum d'absences borne celles qui restent possibles ;
 * 5. le second adhérent est porté par la souscription ;
 * 6. chaque date de l'adhérent ouvre le geste qu'elle permet, et la date d'accueil compte les paniers
 *    reportés qu'elle reçoit.
 *
 * Décor : `SubscriptionFixtureTest`.
 *
 * Lancement : dev/test package=amap file=SubscriptionRecord
 */
class SubscriptionRecordTest extends SubscriptionFixtureTest {

	public function testTheSignedRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $cDistribution);

		[$header, , $data] = $this->read($eContract, $eSubscription);

		$eSubscription = $data->eSubscription;

		// 1. Le titre mène à la fiche client de l'adhérent.
		$this->assertTrue(str_contains($header, '<a href="'.\selling\CustomerUi::url($eSubscription['customerProducer']).'">'), 'le titre ne mène pas à la fiche client de l\'adhérent');

		// 2. La roue.
		$gear = $this->gear($header);

		// Le lien du document porte `data-ajax-download`, dont dépend le téléchargement, quel que soit l'ordre de ses attributs.
		$this->assertEquals(1, preg_match('/<a [^>]*href="'.preg_quote(PdfUi::urlEngagement($eSubscription), '/').'"[^>]*>/', $gear, $match), 'le document n\'est pas dans la roue');
		$this->assertTrue(str_contains($match[0], ' data-ajax-download'), 'le document ne se télécharge pas depuis la roue');
		$this->assertTrue(str_contains($gear, 'href="'.SubscriptionUi::urlUpdateProduct($eSubscription).'"'), 'le changement de formule n\'est pas dans la roue');
		$this->assertTrue(str_contains($gear, 'href="'.SubscriptionUi::urlUpdateSecond($eSubscription).'"'), 'le second adhérent n\'est pas dans la roue');
		$this->assertTrue($eSubscription->assertUpdatePayment(), 'le règlement de la signée ne se change plus : le contrôle de la roue ne peut pas se poser');
		$this->assertTrue(str_contains($gear, 'href="'.SubscriptionUi::urlUpdatePayment($eSubscription).'"'), 'le changement de règlement n\'est pas dans la roue');
		$this->assertTrue(str_contains($gear, SubscriptionUi::urlCancel($eSubscription)), 'la résiliation n\'est plus dans la roue');
		$this->assertFalse(str_contains($gear, 'subscription:doDelete'), 'une signée offre la suppression');
		$this->assertFalse(str_contains($header, SubscriptionUi::urlSign($eSubscription)), 'une signée offre la signature');

		// 4. Ce qu'il a signé.
		$this->assertEquals(8, $eSubscription['billedDistributions'], 'le décor ne facture plus ses huit dates');

		// Un maximum borne les absences : ce qui reste possible.
		$this->tune($eContract, ['absencesMax' => 2]);

		[, , $dataWithMinimum] = $this->read($eContract, $eSubscription);

		$this->assertEquals(2, $dataWithMinimum->absencesAllowed, 'sous un maximum de 2 absences sur 8, la fiche ne dit pas les deux absences possibles');

	}

	public function testTheMemberListsHisDistributions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eCustomer = $this->customer($eStructureAmap, 'Camille', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$line = fn(int $position) => SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($this->nth($cDistribution, $position))
			->get();

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($line(0), [
			'postponedTo' => (string)$this->nth($cDistribution, 2)['id']
		]);

		$this->connect($this->userEmployee);

		$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertEquals([1.0, 0.0], $this->quantities($eSubscription, $this->nth($cDistribution, 1)), 'la date retenue ne remet pas son panier');
		$this->assertTrue(str_contains($html, '<a href="'.SubscriptionDistributionUi::urlAbsent($line(1)).'"'), 'la date retenue n\'ouvre pas la pose d\'une absence');

		$this->assertTrue(str_contains($html, '<a href="'.SubscriptionDistributionUi::urlKeep($line(0)).'"'), 'l\'absence ne s\'annule pas depuis sa ligne');

		$this->assertEquals([2.0, 1.0], $this->quantities($eSubscription, $this->nth($cDistribution, 2)), 'la date d\'accueil ne compte pas le panier qu\'elle reçoit');

	}

	/**
	 * Une formule de deux paniers reporte ses deux paniers : la ligne d'accueil en remet quatre, dont
	 * deux reportés, au pluriel.
	 */
	public function testTheHostLineCountsEveryPostponedBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$input = $this->post($eContract, $this->customer($eStructureAmap, 'Noé', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution->getIds());
		$input['number'] = 2;

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent(
			SubscriptionDistribution::model()
				->select(SubscriptionDistribution::getSelection())
				->whereSubscription($eSubscription)
				->whereDistribution($this->nth($cDistribution, 0))
				->get(),
			['postponedTo' => (string)$this->nth($cDistribution, 2)['id']]
		);

		$this->connect($this->userEmployee);

		$this->assertEquals([4.0, 2.0], $this->quantities($eSubscription, $this->nth($cDistribution, 2)), 'la ligne d\'accueil ne compte pas les deux paniers reportés');

	}

	public function testADraftIsSignedFromTheHeader(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Dorian'), $eProduct, $ePoint, $cDistribution->getIds()));

		[$header, , $data] = $this->read($eContract, $eSubscription);

		// L'adresse s'écrit à la main : par urlSign(), l'assertion suivrait la fonction qu'elle juge.
		$this->assertTrue(
			str_contains($header, '<a href="/amap/subscription:sign?id='.$eSubscription['id'].'&amp;origin=contract"'),
			'le brouillon ne se signe pas depuis l\'en-tête'
		);

		$gear = $this->gear($header);

		$this->assertFalse(str_contains($gear, PdfUi::urlEngagement($eSubscription)), 'un brouillon offre son document');
		$this->assertFalse(str_contains($gear, SubscriptionUi::urlCancel($eSubscription)), 'un brouillon se résilie');
		$this->assertTrue(str_contains($gear, 'subscription:doDelete'), 'un brouillon ne se supprime plus');

		// Le compteur des distributions retenues reste à l'adhérent, sur son brouillon.
		$this->assertEquals(8, $data->counts[SubscriptionDistribution::KEPT], 'le brouillon ne compte plus ses huit distributions retenues');

	}

	public function testTheSecondMemberHasALineOnlyWhenThere(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Elouan'), $eProduct, $ePoint, $cDistribution);
		$eCustomerSecond = $this->customer($eStructureAmap, 'Fanchon');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id']]),
			'le second adhérent est refusé'
		);

		[, , $data] = $this->read($eContract, $eSubscription);

		$this->assertEquals($eCustomerSecond['id'], $data->eSubscription['customerSecond']['id'], 'la souscription ne porte pas le second adhérent');

	}

	/**
	 * L'en-tête et le corps de la fiche, sur ce que la route du producteur prépare : ce sont les deux
	 * appels que fait la vue.
	 */
	private function read(Contract $eContract, Subscription $eSubscription): array {

		$action = $this->executePageAction('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'], [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$uiSubscription = new SubscriptionUi();

		return [
			$uiSubscription->getHeader($data->eStructure, $data->eSubscription, $data->countsByDeliveryDate),
			$uiSubscription->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer),
			$data
		];

	}

	private function gear(string $header): string {

		$start = strpos($header, '<div class="dropdown-list">');

		$this->assertTrue($start !== FALSE, 'la fiche n\'a pas de roue');

		return substr($header, $start);

	}

	/**
	 * Les paniers que la ligne de cette date remet à l'adhérent, et ceux qu'elle accueille d'une autre
	 * date, préparés comme sa fiche les prépare (`SubscriptionDistributionLib::fillGestures()`).
	 */
	private function quantities(Subscription $eSubscription, Distribution $eDistribution): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		$eSubscriptionRead['absencesLeft'] = SubscriptionLib::getAbsencesLeft($eSubscriptionRead, SubscriptionDistributionLib::countBySubscription($eSubscriptionRead));
		SubscriptionDistributionLib::fillGestures($eSubscriptionRead, $cSubscriptionDistribution);

		$eSubscriptionDistribution = $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['distribution']->is($eDistribution))->first();

		return [(float)$eSubscriptionDistribution['quantity'], (float)$eSubscriptionDistribution['quantityHosted']];

	}

}
?>
