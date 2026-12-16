<?php
namespace amap;

/**
 * Où mène l'annulation d'une distribution quand l'adresse qui l'a ouverte se ferme : la page entière,
 * la date déjà annulée et la sélection déjà annulée.
 *
 * Ce qui s'y prouve :
 * 1. la page entière poste l'origine de la liste des distributions, et `doCancelCollection` y mène,
 *    sans saison ni date, avec le succès, en 302 : une date ou plusieurs dates, chacune avec sa clé ;
 *    une origine inconnue mène à la même liste ; le panneau se recharge comme avant, avec ses
 *    nombres ;
 * 2. la lecture `cancel` d'une date annulée, et la lecture `cancelCollection` d'une sélection toute
 *    annulée, mènent à la liste, sans message ; l'origine ne se pose qu'en
 *    page entière ;
 * 3. une sélection dont une seule date est annulée garde son refus, l'annulation n'écrivant que des
 *    dates toutes actives, et le dit par l'alerte du geste ;
 * 4. le geste reposté sur une date déjà annulée rend la même alerte, sans e-mail.
 *
 * Les adresses attendues s'écrivent à la main : un test qui reprend la fonction qu'il juge reste vert
 * quand elle change. La liste n'a plus de saison (décidé le 2026-11-21) : une date annulée est à venir,
 * donc montrée sans « Mois passés ».
 *
 * Décor : `SubscriptionFixtureTest`, une saison de douze semaines réglée par la cagnotte en déduction,
 * et la souscription d'un adhérent.
 *
 * Lancement : dev/test package=amap file=DistributionCancelClosed
 */
class DistributionCancelClosedTest extends SubscriptionFixtureTest {

	const FOUND = 'HTTP/1.1 302 Found';

	public function testTheCancelLandsOnTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cDistribution = $this->cancelScene();

		$list = $this->urlList();

		$this->assertEquals(
			[\RedirectAction::class, $list.'?success='.urlencode('amap\Distribution::canceled'), self::FOUND],
			$this->actionOutcome('amap/distribution:doCancelCollection', ['ids' => [$this->nth($cDistribution, 2)['id']], 'origin' => 'list']),
			'l\'annulation d\'une date en page entière ne mène pas à la liste avec le succès'
		);

		$this->assertEquals(Distribution::CANCELED, $this->status($this->nth($cDistribution, 2)), 'l\'annulation en page entière n\'est pas écrite');

		$this->assertEquals(
			[\RedirectAction::class, $list.'?success='.urlencode('amap\Distribution::canceledSeveral'), self::FOUND],
			$this->actionOutcome('amap/distribution:doCancelCollection', ['ids' => [$this->nth($cDistribution, 3)['id'], $this->nth($cDistribution, 4)['id']], 'origin' => 'list']),
			'l\'annulation de plusieurs dates en page entière ne mène pas à la liste avec le succès'
		);

		$this->assertEquals(
			[\RedirectAction::class, $list.'?success='.urlencode('amap\Distribution::canceled'), self::FOUND],
			$this->actionOutcome('amap/distribution:doCancelCollection', ['ids' => [$this->nth($cDistribution, 7)['id']], 'origin' => 'zz']),
			'une origine inconnue ne mène pas à la liste'
		);

		$this->assertEquals(
			[\ReloadAction::class, 'Distribution::canceledCollection', NULL],
			$this->actionOutcome('amap/distribution:doCancelCollection', ['ids' => [$this->nth($cDistribution, 8)['id']]]),
			'l\'annulation en panneau ne se recharge plus avec son succès'
		);

		$this->assertEquals(
			array_fill(0, 5, Distribution::CANCELED),
			array_map(fn(int $position) => $this->status($this->nth($cDistribution, $position)), [2, 3, 4, 7, 8]),
			'une annulation n\'est pas écrite'
		);

	}

	public function testTheReopenedCancelLandsOnTheSeasonOfItsDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cDistribution = $this->cancelScene();

		$list = $this->urlList();

		$eDistribution = $this->nth($cDistribution, 2);
		$ids = [$this->nth($cDistribution, 3)['id'], $this->nth($cDistribution, 4)['id']];

		$this->assertEquals('list', $this->origin('amap/distribution:cancel', ['id' => $eDistribution['id']], 'http'), 'la page entière de la date ne nomme pas la liste par défaut');
		$this->assertEquals('list', $this->origin('amap/distribution:cancel', ['id' => $eDistribution['id'], 'origin' => 'zz'], 'http'), 'la page entière de la date garde une origine inconnue');
		$this->assertEquals(NULL, $this->origin('amap/distribution:cancel', ['id' => $eDistribution['id'], 'origin' => 'list'], 'ajax'), 'le panneau de la date poste une origine');
		$this->assertEquals('list', $this->origin('amap/distribution:cancelCollection', ['ids' => $ids], 'http'), 'la page entière de la sélection ne nomme pas la liste');
		$this->assertEquals(NULL, $this->origin('amap/distribution:cancelCollection', ['ids' => $ids], 'ajax'), 'le panneau de la sélection poste une origine');

		$this->executePage('amap/distribution:doCancelCollection', ['ids' => [$eDistribution['id']]]);
		$this->executePage('amap/distribution:doCancelCollection', ['ids' => $ids]);

		$this->assertEquals(
			[\RedirectAction::class, $list, self::FOUND],
			$this->actionOutcome('amap/distribution:cancel', ['id' => $eDistribution['id']], 'GET'),
			'la lecture d\'une date annulée ne mène pas à la liste'
		);

		$this->assertEquals(
			[\RedirectAction::class, $list, self::FOUND],
			$this->actionOutcome('amap/distribution:cancelCollection', ['ids' => $ids], 'GET'),
			'la lecture d\'une sélection annulée ne mène pas à la liste'
		);

	}

	public function testAHalfCanceledSelectionKeepsItsRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cDistribution = $this->cancelScene();

		$this->executePage('amap/distribution:doCancelCollection', ['ids' => [$this->nth($cDistribution, 2)['id']]]);

		$this->assertEquals(
			[\FailAction::class, 'amap\\Distribution::cancel.changed', NULL],
			$this->actionOutcome('amap/distribution:cancelCollection', ['ids' => [$this->nth($cDistribution, 2)['id'], $this->nth($cDistribution, 3)['id']]], 'GET'),
			'la lecture d\'une sélection à moitié annulée ne refuse plus l\'annulation'
		);

	}

	/**
	 * Le panneau resté ouvert sur une date qu'un autre membre du bureau vient d'annuler : la page ne
	 * juge que le droit, et l'annulation relue sous le verrou rend l'alerte, sans e-mail, prévenir
	 * coché ou non, et sans transaction laissée ouverte.
	 */
	public function testAStaleCancelSaysItChanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cDistribution = $this->cancelScene();

		$ids = [$this->nth($cDistribution, 2)['id']];

		$this->executePage('amap/distribution:doCancelCollection', ['ids' => $ids]);

		$this->assertEquals(Distribution::CANCELED, $this->status($this->nth($cDistribution, 2)), 'témoin : la première annulation n\'est pas écrite');

		foreach([0, 1] as $notify) {

			$states = \ModuleModel::getTransactionStates();
			$emails = \mail\Email::model()->count();

			$this->assertEquals([\FailAction::class, 'Distribution::cancel.changed'], $this->executePage('amap/distribution:doCancelCollection', ['ids' => $ids, 'notify' => $notify]), 'une date annulée s\'annule de nouveau, prévenir à '.$notify);
			$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus laisse une transaction ouverte, prévenir à '.$notify);
			$this->assertEquals($emails, \mail\Email::model()->count(), 'le refus envoie un e-mail, prévenir à '.$notify);
			$this->assertEquals(Distribution::CANCELED, $this->status($this->nth($cDistribution, 2)), 'le refus change la date, prévenir à '.$notify);

		}

	}

	/** La saison de douze semaines, réglée par la cagnotte en déduction, et la souscription d'un adhérent, jouées au nom du bureau. */
	private function cancelScene(): \Collection {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 12, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages, comme `DistributionCancelPostponeTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		$eContract['paymentDates'] = array_map(fn(int $days) => $this->day($days), [10, 40]);
		ContractLib::update($eContract, ['paymentMode', 'paymentDates']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Hugo'), $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		return $cDistribution;

	}

	private function urlList(): string {
		return '/ferme/'.$this->amap.'/distributions';
	}

	private function origin(string $path, array $get, string $requestedWith): ?string {
		return $this->readOrigin($path, $get, $requestedWith, fn(\stdClass $data) => property_exists($data, 'e') ? ($data->e->offsetExists('origin') ? $data->e['origin'] : 'aucune propriété') : (property_exists($data, 'origin') ? $data->origin : 'aucune propriété'));
	}

	private function status(Distribution $eDistribution): string {
		return Distribution::model()->whereId($eDistribution['id'])->getValue('status');
	}

}
?>
