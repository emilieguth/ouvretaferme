<?php
namespace quotation;

/**
 * La saison d'une cotation de réseau, réglée par le panneau de modification de l'onglet Cotations
 * (`page/quotation.p.php`), et dite en mots dans son tableau (`Quotation::getSeasonRanges()`).
 *
 * Ce qui est tenu ici :
 *
 *   - l'administrateur du réseau règle la saison d'une de ses cotations par le panneau, et
 *     l'écriture garde des mois entiers, sans doublon et dans l'ordre ;
 *   - les plages de la saison se lisent d'un seul tenant, à cheval sur l'année compris ;
 *   - la saison ne se règle ni sur une cotation de base, ni sur celle d'un autre réseau, ni par un
 *     membre qui n'administre pas le réseau, et une saison sans mois est refusée ;
 *   - l'ajout d'une cotation prend la saison postée, et l'année entière quand rien n'est posté ;
 *   - la réponse à une collecte ne demande pas une cotation hors de sa saison
 *     (`ResponseLib::getQuotations()`), c'est le critère de réussite du lot.
 *
 * Le réseau est G7 de `structure\FixtureLib`, le seul réseau du décor qui a un administrateur ; G3
 * sert d'autre réseau. Tout s'écrit dans la transaction de chaque méthode, annulée à la fin.
 *
 * Lancement : dev/test package=quotation file=CommunitySeason
 */
class CommunitySeasonTest extends ResponseRouteTest {

	const ADMIN = 'decor.g7.admin@example.org';

	/** Membre de G3 sans l'administrer, et étranger à G7. */
	const MEMBER = 'decor.f1.admin@example.org';

	const DO_UPDATE = 'quotation/quotation:doUpdate';

	protected function getNetwork(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G7);
	}

	private function getNetworkOther(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G3);
	}

	/**
	 * Une cotation du réseau, par le geste de l'onglet.
	 */
	private function createQuotation(\structure\Structure $eStructureCommunity, string $name, array $input = []): Quotation {

		CommunityLib::createQuotation($eStructureCommunity, $input + [
			'name' => $name,
			'unit' => CommunityLib::getUnits()->first()['id'],
			'sector' => SectorLib::getByCommunity($eStructureCommunity)->first()['id'],
		]);

		return Quotation::model()
			->select(['id', 'community', 'name', 'seasonMonths'])
			->whereCommunity($eStructureCommunity)
			->whereName($name)
			->get();

	}

	private function getSeason(Quotation $eQuotation): array {

		return Quotation::model()
			->select(['seasonMonths'])
			->whereId($eQuotation['id'])
			->get()['seasonMonths'];

	}

	/**
	 * Le panneau de modification envoyé avec ces mois, sur une cotation sans espèce : son champ
	 * Espèce est posté vide, et son nom inchangé.
	 */
	private function update(Quotation $eQuotation, string $email, array $months): array {

		return $this->callRoute('POST', self::DO_UPDATE, $this->getUser($email), post: [
			'id' => (string)$eQuotation['id'],
			'name' => $eQuotation['name'],
			'plant' => '',
			'seasonMonths' => $months,
		]);

	}

	public function testAdministratorSetsSeason(): void {

		$eQuotation = $this->createQuotation($this->getNetwork(), 'zzTest saison réglée');

		// La valeur vide est celle que le champ poste avant ses cases.
		[$action] = $this->update($eQuotation, self::ADMIN, ['', '9', '6', '7', '6', '8', '10']);

		$this->assertEquals(\ReloadAction::class, $action, 'l\'administrateur règle la saison, et l\'onglet se recharge');
		$this->assertEquals([6, 7, 8, 9, 10], $this->getSeason($eQuotation), 'des mois entiers, sans doublon, dans l\'ordre');

	}

	public function testSeasonIsRefused(): void {

		// Les relevés ouverts sur l'autre réseau aussi : c'est alors le droit qui refuse, et non l'état.
		$eFeature = \structure\FeatureLib::readByStructure($this->getNetworkOther());
		$eFeature['hasQuotation'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasQuotation']);
		$this->forgetMemoization();

		$eQuotationOwn = $this->createQuotation($this->getNetwork(), 'zzTest saison du réseau');
		$eQuotationOther = $this->createQuotation($this->getNetworkOther(), 'zzTest saison d\'un autre réseau');

		// La cotation de base se pose dans la transaction quand la base ne la porte pas (`QuotationBaseFixture`)
		$eQuotationBase = $this->getQuotationBase('Courgette verte');

		$seasonBase = $eQuotationBase['seasonMonths'];

		foreach([
			'une cotation de base' => [$eQuotationBase, self::ADMIN],
			'la cotation d\'un autre réseau' => [$eQuotationOther, self::ADMIN],
			'un membre qui n\'administre pas le réseau' => [$eQuotationOther, self::MEMBER],
			'un compte étranger au réseau' => [$eQuotationOwn, self::MEMBER],
		] as $case => [$eQuotation, $email]) {

			[$action] = $this->update($eQuotation, $email, ['6']);

			$this->assertEquals(\NotAllowedAction::class, $action, $case.' : la saison ne se règle pas');

		}

		$this->assertEquals($seasonBase, $this->getSeason($eQuotationBase), 'la cotation de base garde sa saison');
		$this->assertEquals(range(1, 12), $this->getSeason($eQuotationOther), 'celle de l\'autre réseau aussi');
		$this->assertEquals(range(1, 12), $this->getSeason($eQuotationOwn), 'et celle du réseau');

	}

	public function testSeasonWithoutMonthIsRefused(): void {

		$eQuotation = $this->createQuotation($this->getNetwork(), 'zzTest saison vide');

		foreach([
			'aucun mois coché' => [[''], 'Quotation::seasonMonths.empty'],
			'un mois hors de l\'année' => [['', '13'], 'Quotation::seasonMonths.cast'],
			'un mois qui n\'est pas un nombre' => [['', 'mai'], 'Quotation::seasonMonths.cast'],
		] as $case => [$months, $fail]) {

			$this->assertEquals([\FailAction::class, $fail], $this->update($eQuotation, self::ADMIN, $months), $case.' est refusé par '.$fail);

		}

		$this->assertEquals([\FailAction::class, 'Quotation::seasonMonths.cast'], $this->callRoute('POST', self::DO_UPDATE, $this->getUser(self::ADMIN), post: [
			'id' => (string)$eQuotation['id'],
			'name' => $eQuotation['name'],
			'plant' => '',
		]), 'un envoi sans le champ est refusé');

		$this->assertEquals(range(1, 12), $this->getSeason($eQuotation), 'la saison reste celle d\'avant');

	}

	public function testSeasonRanges(): void {

		foreach([
			'toute l\'année' => [range(1, 12), [[1, 12]]],
			'un mois' => [[6], [[6, 6]]],
			'une plage' => [[6, 7, 8, 9, 10, 11], [[6, 11]]],
			'une plage à cheval sur l\'année' => [[1, 2, 3, 9, 10, 11, 12], [[9, 3]]],
			'janvier et décembre' => [[1, 12], [[12, 1]]],
			'deux plages' => [[3, 4, 5, 9, 10], [[3, 5], [9, 10]]],
			'deux plages, dont une à cheval sur l\'année' => [[1, 2, 6, 11, 12], [[6, 6], [11, 2]]],
		] as $case => [$months, $ranges]) {

			$this->assertEquals($ranges, new Quotation(['seasonMonths' => $months])->getSeasonRanges(), $case);

		}

	}

	public function testCreationTakesSeason(): void {

		$eQuotationSeason = $this->createQuotation($this->getNetwork(), 'zzTest saison à l\'ajout', ['seasonMonths' => ['', '4', '3']]);
		$this->assertEquals([3, 4], $eQuotationSeason['seasonMonths'], 'l\'ajout prend la saison postée');

		$eQuotationYear = $this->createQuotation($this->getNetwork(), 'zzTest saison par défaut');
		$this->assertEquals(range(1, 12), $eQuotationYear['seasonMonths'], 'et l\'année entière quand rien n\'est posté');

		$fw = new \FailWatch();

		try {
			$this->createQuotation($this->getNetwork(), 'zzTest saison vide à l\'ajout', ['seasonMonths' => ['']]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Quotation::seasonMonths.empty'), 'un ajout sans mois coché est refusé');

	}

	public function testResponseSkipsOffSeason(): void {

		$this->setClock('2027-02-15 10:00:00');

		$eQuotation = $this->createQuotation($this->getNetwork(), 'zzTest saison de la collecte');

		$this->update($eQuotation, self::ADMIN, ['', '2', '3']);

		// Le témoin : en saison, la réponse la demande. Sans lui, une cotation absente pour une autre
		// raison (filière, exclusion) ferait passer le cas suivant.
		$this->assertTrue(ResponseLib::getQuotations($this->getNetwork(), new Response())->offsetExists($eQuotation['id']), 'en février, la cotation est demandée');

		$this->update($eQuotation, self::ADMIN, ['', '6', '7']);

		$this->assertFalse(ResponseLib::getQuotations($this->getNetwork(), new Response())->offsetExists($eQuotation['id']), 'hors saison, elle ne l\'est plus');

	}

}
?>
