<?php
namespace quotation;

/**
 * Le gel d'une collecte de bout en bout, l'heure figée nuit après nuit : réponses, échéance, gel de
 * 00 h 05 qui attend, arrêté de 04 h 20 réellement écrit par `computeDay()`, gel qui publie.
 *
 * `computeDay()` efface la journée qu'il écrit, dans la transaction de la méthode, qui s'annule.
 *
 * Lancement : dev/test package=quotation file=CollectFreeze
 */
class CollectFreezeTest extends CommunityDecorTest {

	const EMAIL_PREFIX = 'zztest.gelcollecte';

	/**
	 * Une date qui n'appartient à rien, comme dans `ResponseTest` : `computeDay()` efface la journée
	 * entière avant de l'écrire, et n'a ici que le décor à calculer.
	 */
	const DATE = '2020-02-11';

	private function getDate(int $days): string {
		return date('Y-m-d', strtotime(self::DATE.' + '.$days.' days'));
	}

	/**
	 * Le réseau décide seul de son seuil, et la liste des groupes aux relevés actifs, où il se lit,
	 * est mémoïsée dans le processus.
	 */
	private function getMinimum(): int {
		ReferenceLib::forgetCommunities();
		return \structure\CommunityLib::getByStructure($this->eStructureNetwork)['quotationMinimum'];
	}

	private function getQuotation(): Quotation {

		return $this->getQuotationBaseInSeason((int)date('n', strtotime(self::DATE)));

	}

	/**
	 * Une collecte qui s'achève ce jour, et autant de réponses complètes que demandé : une ligne de
	 * réponse, son prix et la trace que `CollectLib::addAnswers()` compte. Sans `$answer`, ces prix
	 * restent valides sans que personne ait répondu à cette collecte.
	 */
	private function seedAnswered(Quotation $eQuotation, int $count, bool $answer = TRUE): Collect {

		$eCollect = $this->seedCollect(self::DATE, TRUE, 'zzTest collecte gel');
		$eCountry = \user\Country::model()->select(['id', 'code'])->whereCode('FR')->get();

		for($rank = 1; $rank <= $count; $rank++) {

			// `build()` ne vaut que pour un formulaire : le décor veut exactement ces valeurs.
			$eResponse = new Response([
				'community' => $this->eStructureNetwork,
				'name' => 'zzTest gel collecte '.$rank,
				'email' => self::EMAIL_PREFIX.'.'.$rank.'@example.org',
				'legalPostcode' => '69003',
				'legalCountry' => $eCountry,
				'organic' => Response::YES,
			]);

			ResponseLib::create($eResponse);

			SuggestionLib::create(new Suggestion([
				'response' => $eResponse,
				'quotation' => $eQuotation,
				'type' => Suggestion::PRIVATE,
				'price' => 3.0 + $rank / 100,
				'startsAt' => self::DATE,
				'endsAt' => SuggestionLib::getValidUntil(),
			]));

			if($answer === FALSE) {
				continue;
			}

			CollectResponseLib::answer($eCollect, $eResponse);

			// `answer()` date par le `NOW()` de la base, que l'heure figée ne déplace pas.
			CollectResponse::model()
				->whereCollect($eCollect)
				->whereResponse($eResponse)
				->update(['answeredAt' => \Clock::datetime()]);

		}

		return $eCollect;

	}

	private function read(Collect $eCollect): Collect {
		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);
	}

	/**
	 * La variante que le réseau publie par défaut : celle avec les fermes hors réseau emprunte le
	 * détail de toute la dev, et ne dirait rien du décor.
	 */
	private function countPrices(Collect $eCollect): int {
		return CollectPrice::model()->whereCollect($eCollect)->whereOutside(FALSE)->count();
	}

	/**
	 * La passe de 04 h 20 telle que la lance son cron, à l'heure figée du jour demandé.
	 */
	private function computeAt(string $date): void {

		$this->setClock($date.' 04:20:00');
		ReferenceLib::computeDay(ReferenceLib::getCurrentDate());

	}

	private function freezeAt(string $date): void {

		$this->setClock($date.' 00:05:00');
		CollectLib::freeze();

	}

	private function assertPublishedRoute(Collect $eCollect, int $expected, string $message): void {

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id']);

		$this->assertEquals($expected, $data->eCollect['cQuotationPublished']->count(), $message);

	}

	public function testPricesWaitForTheReferenceThenPublish(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setClock(self::DATE.' 12:00:00');
		$eQuotation = $this->getQuotation();

		// Une série paire : sa médiane tombe entre deux prix à deux décimales, donc sur une troisième,
		// que le gel doit arrondir pour passer `build()`.
		$count = $this->getMinimum() + ($this->getMinimum() % 2);

		$eCollect = $this->seedAnswered($eQuotation, $count);

		$this->assertEquals($this->getDate(3), $eCollect->getPricesDate(), 'la date annoncée est la nuit du gel');
		$this->assertTrue($eCollect->isPricesLate() === FALSE, 'et n\'est pas passée');

		$this->setClock(self::DATE.' 23:59:00');
		CollectLib::freeze();
		$this->assertFalse($this->read($eCollect)->isFrozen(), 'le jour de l\'échéance, la collecte est ouverte et rien ne se gèle');

		$this->freezeAt($this->getDate(1));
		$this->assertFalse($this->read($eCollect)->isOpen(), 'le lendemain elle est terminée');
		$this->assertFalse($this->read($eCollect)->isFrozen(), 'mais sans arrêté à sa date, le gel attend');
		$this->assertEquals(0, $this->countPrices($eCollect), 'et n\'écrit aucun prix');

		$this->freezeAt($this->getDate(2));
		$this->assertFalse($this->read($eCollect)->isFrozen(), 'à J+2 00:05, l\'arrêté n\'est toujours pas écrit');

		$this->computeAt($this->getDate(2));
		$this->assertTrue(ReferenceDailyLib::existsByDate(self::DATE), 'à J+2 04:20, le cron écrit le détail de la date d\'échéance');

		$this->freezeAt($this->getDate(3));

		$eCollectFrozen = $this->read($eCollect);

		$this->assertTrue($eCollectFrozen->isFrozen(), 'à J+3 00:05, le gel passe');
		$this->assertEquals($count, $eCollectFrozen['answered'], 'une réponse complète se compte, chacune');

		$eCollectPrice = CollectPrice::model()
			->select(['productMedian'])
			->whereCollect($eCollect)
			->whereOutside(FALSE)
			->whereArea((string)$this->eStructureNetwork['id'])
			->whereOrganic(CollectPrice::ALL)
			->whereQuotation($eQuotation)
			->get();

		$this->assertEquals(round(3.0 + ($count + 1) / 200, 2), $eCollectPrice['productMedian'], 'la médiane d\'une série paire est écrite, arrondie');
		$this->assertTrue($this->countPrices($eCollect) > 0, 'les prix sont écrits');
		$this->assertPublishedRoute($eCollect, 1, 'et l\'écran publie la cotation');

	}

	/**
	 * Le gel calcule sur tout prix valide, sans regarder qui a répondu à cette collecte : aucune
	 * réponse n'empêche des prix, et rien ne doit dire avant lui qu'il n'y en aura pas.
	 */
	public function testPricesWithoutAnswerPublishAtFreeze(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setClock(self::DATE.' 12:00:00');
		$eQuotation = $this->getQuotation();

		$eCollect = $this->seedAnswered($eQuotation, $this->getMinimum(), FALSE);

		$this->freezeAt($this->getDate(1));
		$this->assertTrue($this->read($eCollect)->isPricesPending(), 'terminée sans réponse, elle attend son calcul');

		$this->computeAt($this->getDate(2));
		$this->freezeAt($this->getDate(3));

		$eCollectFrozen = $this->read($eCollect);

		$this->assertEquals(0, $eCollectFrozen['answered'], 'figée, personne n\'a répondu');
		$this->assertFalse($eCollectFrozen->isPricesPending(), 'et plus rien n\'est attendu');
		$this->assertTrue($this->countPrices($eCollect) > 0, 'mais les prix valides sont écrits');
		$this->assertPublishedRoute($eCollect, 1, 'et l\'écran publie la cotation');

	}

	/**
	 * Une collecte que son détail laisse sous le seuil : figée sans prix, décompte non nul, ce qui
	 * doit se dire autrement qu'une absence de réponse.
	 */
	public function testUnderMinimumFreezesWithoutPrices(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setClock(self::DATE.' 12:00:00');
		$eQuotation = $this->getQuotation();

		$eCollect = $this->seedAnswered($eQuotation, $this->getMinimum() - 1);

		$this->computeAt($this->getDate(2));
		$this->freezeAt($this->getDate(3));

		$eCollectFrozen = $this->read($eCollect);

		$this->assertTrue($eCollectFrozen->isPricesLate(), 'sa date est passée sans rien annoncer de plus');
		$this->assertEquals($this->getMinimum() - 1, $eCollectFrozen['answered'], 'les réponses restent comptées');
		$this->assertEquals(0, $this->countPrices($eCollect), 'aucun prix sous le seuil');

	}

	/**
	 * Une collecte hors de la rétention sans détail : le détail n'arrivera plus, attendre la
	 * laisserait sans décompte pour toujours.
	 */
	public function testOutOfRetentionFreezesWithoutPrices(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setClock(self::DATE.' 12:00:00');

		$eCollect = $this->seedCollect(self::DATE, TRUE, 'zzTest collecte gel');

		$this->freezeAt($this->getDate(ReferenceLib::DAILY_RETENTION + 1));

		$this->assertTrue($this->read($eCollect)->isFrozen(), 'passé la rétention, le gel fige le décompte');
		$this->assertEquals(0, $this->countPrices($eCollect), 'sans aucun prix');

	}

	/**
	 * Tous les écrans répondent par la même attente et le même partage : tant qu'elle n'est pas
	 * figée, une collecte attend son calcul, quelles que soient ses réponses ; figée sans prix, elle
	 * n'a eu aucune réponse, ou trop peu, ou au-dessus du seuil une cause qui ne se connait plus.
	 */
	public function testPricesEmptyFollowsTheAnswers(): void {

		$build = fn(?int $frozen, int $answered) => new Collect([
			'id' => 1,
			'endsAt' => self::DATE,
			'closedAt' => NULL,
			'answered' => $frozen,
			'answers' => ['answered' => $answered, 'total' => 8],
			'aggregated' => TRUE,
		]);

		$this->assertTrue($build(NULL, 0)->isPricesPending(), 'sans réponse et pas de gel, le calcul reste à venir : il lit tout prix valide');
		$this->assertTrue($build(NULL, 1)->isPricesPending(), 'avec des réponses aussi');
		$this->assertFalse($build(1, 1)->isPricesPending(), 'figée, plus rien n\'est attendu');

		$ui = new CollectUi();

		$eStructureCommunity = new \structure\Structure(['type' => \structure\Structure::COMMUNITY, 'communityType' => \structure\Structure::NETWORK]);

		$none = $ui->getPricesEmpty($eStructureCommunity, $build(0, 0), 5);
		$pending = $ui->getPricesEmpty($eStructureCommunity, $build(NULL, 4), 5);
		$under = $ui->getPricesEmpty($eStructureCommunity, $build(4, 4), 5);
		$over = $ui->getPricesEmpty($eStructureCommunity, $build(5, 5), 5);

		$this->assertEquals(4, count(array_unique([$none, $pending, $under, $over])), 'quatre situations, quatre réponses');
		$this->assertEquals($pending, $ui->getPricesEmpty($eStructureCommunity, $build(NULL, 0), 5), 'avant le gel, le décompte ne change rien à ce qui se dit');

	}

	/**
	 * L'export sans collecte lit le dernier arrêté du réseau : fermé tant qu'une collecte est
	 * ouverte, et par elle seule.
	 */
	public function testExportWithoutCollectClosedWhileOneIsOpen(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setClock(self::DATE.' 12:00:00');

		$query = ['scope' => PdfLib::COMMUNITY, 'type' => Reference::PRIVATE];

		$this->assertTrue($this->callRoute($this->eUserAdmin, $this->getPath().'/export', $query)->action !== \NotExpectedAction::class, 'aucune collecte ouverte, l\'export n\'est pas refusé');

		$eCollect = $this->seedCollect($this->getDate(30), TRUE, 'zzTest collecte gel');

		$this->assertEquals(\NotExpectedAction::class, $this->callRoute($this->eUserAdmin, $this->getPath().'/export', $query)->action, 'une collecte ouverte, il l\'est');

		CollectLib::close($eCollect);

		$this->assertTrue($this->callRoute($this->eUserAdmin, $this->getPath().'/export', $query)->action !== \NotExpectedAction::class, 'la collecte close, il ne l\'est plus');

	}

}
?>
