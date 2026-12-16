<?php
namespace amap;

/**
 * Les colonnes facultatives de la liste des adhérents (`CustomerLib::getColumnsFilled()`) : une
 * colonne paraît dès qu'une ligne de la page la remplit, et seulement alors. Adhésion et Permanence
 * ne se lisent que sous leur fonctionnalité, la page ne posant pas leurs propriétés sans elle.
 *
 * Les adhérents se montent en mémoire, avec les seules propriétés que la page leur pose : le calcul
 * ne lit rien en base.
 *
 * Lancement : dev/test package=amap file=CustomerColumns
 */
class CustomerColumnsTest extends \Test {

	public function testAColumnThatNoRowFillsIsNotShown(): void {

		$cCustomer = new \Collection([
			1 => $this->customer(),
			2 => $this->customer()
		]);

		$this->assertEquals([], CustomerLib::getColumnsFilled($cCustomer, TRUE, TRUE), 'une colonne que personne ne remplit est affichée');

	}

	public function testOneFilledRowShowsItsColumn(): void {

		$eCustomerContract = $this->customer();
		$eCustomerContract['contracts'] = 2;

		$eCustomerAbsent = $this->customer();
		$eCustomerAbsent['cDistributionAbsent'] = new \Collection([1 => new Distribution(['id' => 1])]);

		$cCustomer = new \Collection([
			1 => $this->customer(),
			2 => $eCustomerContract,
			3 => $eCustomerAbsent
		]);

		$this->assertEquals(['contracts', 'absences'], CustomerLib::getColumnsFilled($cCustomer, TRUE, TRUE), 'les colonnes remplies par une seule ligne ne sont pas toutes posées');

		$eCustomerVolunteer = $this->customer();
		$eCustomerVolunteer['eVolunteerNext'] = new Volunteer(['id' => 1]);

		$this->assertEquals(['duties'], CustomerLib::getColumnsFilled(new \Collection([1 => $eCustomerVolunteer]), TRUE, TRUE), 'une permanence à venir ne pose pas la colonne Permanence');

	}

	public function testMembershipIsAColumnLikeTheOthers(): void {

		$eCustomerNext = $this->customer();
		$eCustomerNext['eMembershipNext'] = new Membership(['id' => 1]);

		$this->assertEquals(['membership'], CustomerLib::getColumnsFilled(new \Collection([1 => $eCustomerNext]), TRUE, TRUE), 'une adhésion à venir ne pose pas la colonne Adhésion');

		$eCustomerCurrent = $this->customer();
		$eCustomerCurrent['eMembership'] = new Membership(['id' => 2]);

		$this->assertEquals(['membership'], CustomerLib::getColumnsFilled(new \Collection([1 => $eCustomerCurrent]), TRUE, TRUE), 'une adhésion en cours ne pose pas la colonne Adhésion');

	}

	public function testAFeatureOffLeavesItsColumnOutWithoutReadingIt(): void {

		$eCustomer = new \selling\Customer([
			'contracts' => 1,
			'cDistributionAbsent' => new \Collection()
		]);

		$this->assertEquals(['contracts'], CustomerLib::getColumnsFilled(new \Collection([1 => $eCustomer]), FALSE, FALSE), 'sans adhésion ni permanence, la liste lit leurs propriétés ou pose leurs colonnes');

	}

	private function customer(): \selling\Customer {

		return new \selling\Customer([
			'eMembership' => new Membership(),
			'eMembershipNext' => new Membership(),
			'contracts' => 0,
			'eVolunteerNext' => new Volunteer(),
			'cDistributionAbsent' => new \Collection()
		]);

	}

}
?>
