<?php
namespace amap;

/**
 * Les adhérents que le bureau dispense des permanences de la charte : une ligne par fiche dispensée,
 * retirée quand le bureau retire la dispense. Ni date de fin ni motif : la dispense vaut jusqu'à
 * son retrait, d'une année sur l'autre.
 *
 * Un dispensé se lit partout comme dans une AMAP dont la charte ne fixe aucun nombre : son écran
 * ne compte rien contre lui (`VolunteerLib::getPeriodForSpace()`), et le bilan le sort des
 * adhérents qui doivent les permanences (`ReviewLib::getDuties()`). Il peut toujours en prendre une.
 */
class DutyExemptionLib extends DutyExemptionCrud {

	public static function getByCustomer(\selling\Customer $eCustomer): DutyExemption {

		return DutyExemption::model()
			->select(DutyExemption::getSelection())
			->whereCustomer($eCustomer)
			->get();

	}

	public static function isExempt(\selling\Customer $eCustomer): bool {

		return DutyExemption::model()
			->whereCustomer($eCustomer)
			->exists();

	}

	/** @return list<int> les identifiants des fiches que le bureau dispense dans cette AMAP */
	public static function getCustomersByAmap(\structure\Structure $eStructureAmap): array {

		$eStructureAmap->expects(['id']);

		return DutyExemption::model()
			->select('customer')
			->whereAmap($eStructureAmap)
			->getColumn('customer')
			->getIds();

	}

	/**
	 * Pose `dutyExempt` sur chaque fiche de la liste : vrai pour une fiche dispensée. Une seule lecture
	 * pour la page, bornée à l'AMAP.
	 */
	public static function fillForCustomers(\structure\Structure $eStructureAmap, \Collection $cCustomer): void {

		$exempt = array_fill_keys(self::getCustomersByAmap($eStructureAmap), TRUE);

		foreach($cCustomer as $eCustomer) {
			$eCustomer['dutyExempt'] = isset($exempt[$eCustomer['id']]);
		}

	}

	/** La dispense de cette fiche. L'AMAP de la ligne est celle de la fiche, jamais celle d'une adresse. */
	public static function exempt(\selling\Customer $eCustomer): void {

		$eCustomer->expects(['id', 'structure']);

		self::create(new DutyExemption([
			'amap' => $eCustomer['structure'],
			'customer' => $eCustomer
		]));

	}

	/** Le retrait de la dispense : la ligne de la fiche s'en va, et son absence vaut « non dispensé ». */
	public static function unexempt(\selling\Customer $eCustomer): void {

		$eDutyExemption = self::getByCustomer($eCustomer);

		if($eDutyExemption->notEmpty()) {
			self::delete($eDutyExemption);
		}

	}

	/**
	 * Deux clics, ou deux onglets ouverts sur la même fiche, n'écrivent qu'une ligne : la seconde
	 * écriture se heurte à `UNIQUE (customer)`, et la dispense qu'elle demandait est déjà là.
	 */
	public static function create(DutyExemption $e): void {

		try {
			DutyExemption::model()->insert($e);
		} catch(\DuplicateException) {
		}

	}

	/**
	 * La fusion de deux fiches d'adhérent : la dispense de la fiche absorbée passe à la fiche conservée.
	 *
	 * ⚠️ Supprime avant de déplacer, sur le modèle de `RemindStopLib::updateCustomer()` : `UNIQUE
	 * (customer)` refuse la seconde ligne quand les deux fiches étaient dispensées.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		$eDutyExemptionFrom = self::getByCustomer($eCustomerFrom);

		if($eDutyExemptionFrom->empty()) {
			return;
		}

		if(self::getByCustomer($eCustomerTo)->notEmpty()) {
			self::delete($eDutyExemptionFrom);
		} else {
			$eDutyExemptionFrom['customer'] = $eCustomerTo;
			self::update($eDutyExemptionFrom, ['customer']);
		}

	}

}
?>
