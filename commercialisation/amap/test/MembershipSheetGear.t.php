<?php
namespace amap;

/**
 * La roue de chaque adhésion dans « Son adhésion », sur la fiche de l'adhérent (`MembershipUi::getHistory()`),
 * qui porte les gestes de la vue « Toutes » de l'ancienne page Cotisations sur les adhésions autres que
 * l'adhésion retenue par la liste.
 *
 * Ce qui s'y prouve :
 *
 * 1. un renouvellement enregistré d'avance porte sa roue sur la fiche, et se supprime par elle :
 *    l'adhésion en cours reste ;
 * 2. une adhésion expirée garde sa roue, sans « Modifier l'adhésion », et se supprime tant que sa
 *    cotisation n'est ni réglée ni facturée ;
 * 3. un référent qui n'est pas du bureau lit le tableau sans aucune roue ni sa colonne.
 *
 * Décor : `MembershipDueFixtureTest`.
 *
 * Lancement : dev/test package=amap file=MembershipSheetGear
 */
class MembershipSheetGearTest extends MembershipDueFixtureTest {

	public function testTheSheetDeletesARenewalRecordedInAdvance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);

		$eMembership = $this->adhere($eStructure, 'Anouk', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));
		$eMembershipNext = $this->adhereAgain($eStructure, $eMembership, 'Plein', $this->shift('+ 1 year'), $this->shift('+ 2 years - 1 day'));

		$html = new MembershipUi()->getHistory($this->sheetData($eMembership['customer'])->cMembership);

		$this->assertEquals(
			[TRUE, TRUE, TRUE],
			[
				str_contains($html, 'href="'.MembershipUi::urlUpdate($eMembershipNext).'"'),
				str_contains($html, 'data-ajax="/amap/membership:doDelete" post-id="'.$eMembershipNext['id'].'"'),
				str_contains($html, 'data-ajax="/amap/membership:doDelete" post-id="'.$eMembership['id'].'"')
			],
			'la fiche ne porte pas la roue du renouvellement et celle de l\'adhésion en cours'
		);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doDelete', ['id' => $eMembershipNext['id']]), 'le renouvellement ne se supprime pas depuis la fiche');

		$this->assertEquals([$eMembership['id']], array_values($this->sheetData($eMembership['customer'])->cMembership->getIds()), 'la fiche garde le renouvellement supprimé, ou perd l\'adhésion en cours');

	}

	public function testAnExpiredMembershipIsNotModifiable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);

		$eMembership = $this->adhere($eStructure, 'Basile', 'Plein', $this->shift('- 2 years'), $this->shift('- 1 year - 1 day'));

		$cMembership = $this->sheetData($eMembership['customer'])->cMembership;

		$this->assertEquals(Membership::EXPIRED, $cMembership->first()['status'], 'témoin : l\'adhésion de Basile n\'est pas expirée');

		$html = new MembershipUi()->getHistory($cMembership);

		$this->assertEquals(
			[FALSE, TRUE],
			[
				str_contains($html, 'href="'.MembershipUi::urlUpdate($eMembership).'"'),
				str_contains($html, 'data-ajax="/amap/membership:doDelete" post-id="'.$eMembership['id'].'"')
			],
			'l\'adhésion expirée se modifie, ou ne se supprime pas, sa cotisation n\'étant pas réglée'
		);

	}

	public function testAReferentReadsNoGear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Plein' => 25.0], [\payment\MethodLib::CASH]);

		$eMembership = $this->adhere($eStructure, 'Chloé', 'Plein', \Clock::date(), $this->shift('+ 1 year - 1 day'));

		$cMembership = $this->sheetData($eMembership['customer'])->cMembership;

		$this->assertTrue(str_contains(new MembershipUi()->getHistory($cMembership), 'post-id="'.$eMembership['id'].'"'), 'témoin : le bureau n\'a pas la roue');

		// Le producteur rattaché comme `ConfigurationCalendarTest::link()` le rattache, puis le référent désigné
		// sans `build()` : la désignation n'est pas ce que le cas éprouve, `ReferentTest` la juge par sa route.
		$eProducer = new Producer([
			'amap' => $eStructure,
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		ReferentLib::create(new Referent([
			'producer' => $eProducer,
			'user' => $this->getUser($this->userEmployee)
		]));

		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));

		$html = new MembershipUi()->getHistory($cMembership);

		$this->assertEquals(
			[FALSE, FALSE, 4],
			[$cMembership->first()->canUpdate(), str_contains($html, 'post-id="'.$eMembership['id'].'"'), substr_count($html, '</th>')],
			'le référent hors du bureau a la roue de l\'adhésion, ou sa colonne'
		);

	}

}
?>
