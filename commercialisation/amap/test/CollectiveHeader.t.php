<?php
namespace amap;

/**
 * Les têtes des écrans du collectif (B3 L7a, chantier dashboard) : adhérents, distributions,
 * permanences, demandes et producteurs.
 *
 * Ce que le contrôle tient : hors du bureau, la tête des producteurs ne propose pas d'inviter ;
 * « Sélectionner » et « Terminé » mènent aux adresses qui entrent dans le mode sélection et en
 * sortent, et le formulaire public des demandes s'ouvre à son adresse.
 *
 * Tout se monte en mémoire : ces têtes ne lisent que l'identifiant de la structure, des comptes et un
 * rôle, posés ici. Rien n'est écrit, d'où l'absence de décor et de transaction.
 */
class CollectiveHeaderTest extends \Test {

	const STRUCTURE = 999999999;

	public function testListHeadsHaveOnePlainCreation(): void {

		$eStructure = $this->structure();

		$this->assertTrue(new CustomerUi()->getTitle($eStructure, [\selling\Customer::ACTIVE => 12, \selling\Customer::INACTIVE => 0], 12, \selling\Customer::ACTIVE, [], '') !== '', 'la tête des adhérents ne se rend plus');

		$eRole = new \structure\Role(['id' => 3]);
		$cProducer = new \Collection([1 => new Producer(['id' => 1])]);

		// La réponse que la page pose (`page/producer.p.php`), que `AmapCloseTest` éprouve sur une AMAP fermée.
		$eStructure['inviteCreate'] = TRUE;
		$eStructure['inviteFull'] = FALSE;

		// L'adresse se cherche encodée : elle porte plusieurs paramètres, que le lien échappe.
		$this->assertTrue(str_contains(new ProducerUi()->getTitle($eStructure, $cProducer, $eRole), encode(ProducerUi::urlInvite($eStructure, $eRole))), 'le bureau ne peut plus inviter un producteur');
		$this->assertFalse(str_contains(new ProducerUi()->getTitle($eStructure, $cProducer, $eRole, bureau: FALSE), encode(ProducerUi::urlInvite($eStructure, $eRole))), 'hors du bureau, la tête offre encore d\'inviter un producteur');

	}

	public function testToolsAreTitledIcons(): void {

		$eStructure = $this->structure();

		$this->assertTrue(str_contains(new MembershipRequestUi()->getTitle($eStructure), 'href="'.MembershipRequestUi::urlPublic($eStructure).'" target="_blank"'), 'le formulaire public ne s\'ouvre plus à côté, à son adresse');

		$this->assertTrue(new DutyUi()->getTitle() !== '', 'la tête des permanences ne se rend plus');

	}

	/**
	 * « Sélectionner » est passé au titre du calendrier (décidé le 2026-11-21), que `DistributionLinearTest`
	 * rend avec l'écran : la tête n'en porte plus, ni sa saison, et l'adresse de l'écran garde ses deux
	 * bascules sans rien d'autre.
	 */
	public function testDistributionsSelectionLeavesTheHead(): void {

		$eStructure = $this->structure();
		$summary = DistributionLib::getSummary(new \Collection());

		$head = new DistributionUi()->getTitle($eStructure, $summary, NULL, TRUE, TRUE, TRUE, FALSE);

		$this->assertFalse(str_contains($head, 'select=1'), 'la tête porte encore « Sélectionner »');
		$this->assertFalse(str_contains($head, 'season='), 'la tête choisit encore une saison');

		$url = \structure\StructureUi::urlAmapDistributions($eStructure);

		$this->assertEquals($url, DistributionUi::urlList($eStructure), 'l\'écran a une adresse à paramètres');
		$this->assertEquals($url.'?past=1&select=1', DistributionUi::urlList($eStructure, TRUE, TRUE), 'les deux bascules ne se posent pas ensemble');

	}

	private function structure(): \structure\Structure {
		return new \structure\Structure(['id' => self::STRUCTURE, 'type' => \structure\Structure::AMAP, 'status' => \structure\Structure::ACTIVE]);
	}

}
?>
