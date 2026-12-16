<?php
namespace amap;

/**
 * Le nombre de règlements quand le producteur, le bureau ou un référent inscrit un adhérent
 * (`SubscriptionUi::getEnrollForm()`) : la marche « La signature » porte les cartes du formulaire
 * de l'adhérent, minimum par échéance compris, par le même composant
 * (`SubscriptionUi::getPaymentCountChoices()`), et chaque geste les refait par la même réponse.
 *
 * Ce qui s'y prouve :
 * 1. au premier rendu, le formulaire d'inscription porte les mêmes cartes que celui de l'adhérent,
 *    et chaque nœud que la réponse d'un geste remplace ;
 * 2. la réponse `plannedEnroll` rend les cartes que `planned` rend à l'adhérent pour la même saisie,
 *    les nombres que le minimum réunit compris, et la phrase du règlement de celui qui inscrit, qui
 *    dit qu'aucun moyen n'est accepté ;
 * 3. la section du formulaire de plusieurs contrats, qui passe par la même réponse
 *    (`$viewPaymentCounts`, subscription.v.php), refait toujours ses cartes et sa phrase sous
 *    l'identifiant de son contrat.
 *
 * Décor : `SubscriptionFixtureTest`, huit jeudis et un contrat ouvert, réglé sous l'échéancier sur
 * trois dates, en 1, 2 ou 3 fois, au minimum de 250 € ; à 86,25 € la distribution, la saison vaut
 * 690 €, en 1 fois ou en 2 fois de 345 €.
 *
 * Lancement : dev/test package=amap file=SubscriptionEnrollPaymentCount
 */
class SubscriptionEnrollPaymentCountTest extends SubscriptionFixtureTest {

	public function testTheEnrollFormOffersTheCardsOfTheAdherent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->enrollScene();

		$enroll = $this->subscribeForm($eStructureAmap, $eContract, TRUE);
		$subscribe = $this->subscribeForm($eStructureAmap, $eContract, FALSE);

		$this->assertTrue(count($this->paymentCounts($subscribe)) > 1, 'témoin : le formulaire de l\'adhérent ne propose pas plusieurs cartes');
		$this->assertEquals($this->paymentCounts($subscribe), $this->paymentCounts($enroll), 'celui qui inscrit ne lit pas les cartes de l\'adhérent');

		foreach([SubscriptionUi::getPaymentCountsId(NULL), SubscriptionUi::getRulePaymentId(NULL)] as $id) {
			$this->assertTrue(str_contains($enroll, 'id="'.$id.'"'), '#'.$id.' manque au premier rendu du formulaire d\'inscription, la réponse n\'a rien à remplacer');
		}

	}

	public function testTheGestureOfTheOneWhoEnrollsRedoesTheCards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->enrollScene();

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));
		$input = ['paymentCount' => '3'] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$enroll = $this->replaced($this->renderPlanned($input, 'plannedEnroll'));

		$this->connect($this->userEmployee);

		$subscribe = $this->replaced($this->renderPlanned($input));

		$counts = '#'.SubscriptionUi::getPaymentCountsId(NULL);

		$this->assertTrue(isset($enroll[$counts]), 'la réponse de celui qui inscrit ne refait pas les cartes');
		$this->assertEquals($subscribe[$counts] ?? NULL, $enroll[$counts] ?? NULL, 'celui qui inscrit ne lit pas après un geste les cartes que l\'adhérent lit');
		$this->assertEquals([['radio', '1', FALSE], ['radio', '3', TRUE]], $this->paymentCounts($enroll[$counts] ?? ''), 'au minimum de 250 €, 2 et 3 fois ne font pas une carte qui poste le 3 choisi');

		// Sans moyen accepté, seule la phrase de celui qui inscrit le dit : elle est la sienne.
		$this->connect(self::USER);
		$this->tune($eContract, ['paymentMethods' => []]);
		$this->connect($this->userProducer);

		$rule = '#'.SubscriptionUi::getRulePaymentId(NULL);

		$data = $this->plannedData($input, 'plannedEnroll');
		$enroll = $this->replaced($this->renderPlanned($input, 'plannedEnroll'));

		$this->assertTrue(
			SubscriptionUi::getSubscribeRulePayment($data->eContract, $data->eSubscription, TRUE, FALSE) !== SubscriptionUi::getSubscribeRulePayment($data->eContract, $data->eSubscription, TRUE, TRUE),
			'témoin : sans moyen accepté, la phrase de celui qui inscrit est celle de l\'adhérent'
		);
		$this->assertEquals(SubscriptionUi::getSubscribeRulePayment($data->eContract, $data->eSubscription, TRUE, TRUE), $enroll[$rule] ?? NULL, 'la réponse de celui qui inscrit ne refait pas sa phrase du règlement');

	}

	public function testASectionOfTheSelectionRedoesItsOwnCards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->enrollScene();

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$contract = $eContract['id'];

		$replaced = $this->replaced($this->renderPlanned([
			'section' => $contract,
			'shopPoint' => [$contract => $ePoint['id']],
			'product' => [$contract => $eProduct['id']],
			'number' => [$contract => '1'],
			'kept' => [$contract => $cDistribution->getIds()],
			'paymentCount' => [$contract => '3']
		], 'plannedSelection'));

		foreach([SubscriptionUi::getPaymentCountsId($contract), SubscriptionUi::getRulePaymentId($contract)] as $id) {
			$this->assertTrue(isset($replaced['#'.$id]), 'la section ne refait pas #'.$id.' sous l\'identifiant de son contrat');
		}

		foreach([SubscriptionUi::getPaymentCountsId(NULL), SubscriptionUi::getRulePaymentId(NULL)] as $id) {
			$this->assertFalse(isset($replaced['#'.$id]), 'la section refait #'.$id.', le nœud du formulaire d\'un seul contrat');
		}

	}

	/**
	 * Le contrat du décor à 690 € la saison, sous l'échéancier, à trois dates, en 1, 2 ou 3 fois, au
	 * minimum de 250 €, l'heure posée la veille de la première date, sous le compte du producteur.
	 */
	private function enrollScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 86.25);

		$dueDates = array_map(fn(int $position) => $this->getDeliveryDate($this->nth($cDistribution, $position)), [0, 3, 6]);

		// Sans `build()`, que la marche du règlement éprouve ailleurs (`SubscriptionPaymentMinimum`).
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates, 'paymentCounts' => [1, 2, 3], 'paymentMin' => 250]);

		$this->setClock(new \DateTimeImmutable($dueDates[0])->modify('-1 day')->format('Y-m-d').' 10:00:00');

		$this->connect($this->userProducer);

		return [$eStructureAmap, ContractLib::getById($eContract['id'], Contract::getSelection()), $eProduct, $ePoint, $cDistribution];

	}

	/** Les nœuds que la réponse d'un geste remplace en entier, par leur cible. */
	private function replaced(array $instructions): array {

		$replaced = [];

		foreach($instructions as [$target, $method, $html]) {
			if($method === 'outerHtml') {
				$replaced[$target] = $html;
			}
		}

		return $replaced;

	}

	/** Ce que postent les champs `paymentCount` d'un rendu : leur type, leur valeur, et s'ils sont cochés. */
	private function paymentCounts(string $html): array {

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NOERROR);

		$inputs = [];

		foreach(new \DOMXPath($document)->query('//input[@name="paymentCount"]') as $input) {
			$inputs[] = [$input->getAttribute('type'), $input->getAttribute('value'), $input->hasAttribute('checked')];
		}

		return $inputs;

	}

}
