<?php
namespace asset;

/**
 * Passer une fiche enregistrée « Sans » amortissement en linéaire.
 *
 * Le contrôle `economicMode.incompatible` (et son jumeau fiscal) interrogeait
 * `AmortizationLib::isAmortizable($this)`, qui répond FALSE pour toute fiche existante dont le mode
 * enregistré est « Sans ». Au moment du contrôle, c'est encore l'ancien mode que porte l'élément :
 * une fiche « Sans » ne pouvait donc jamais recevoir de plan, quel que soit son compte. Le mode
 * posté est celui que le contrôle doit juger, et la seule question qui lui reste est celle du compte.
 *
 * Cas vu le 28/09/2026 sur une structure : un parking repris au 2112 sans plan, reclassé en 2121 par une
 * OD, dont la fiche refusait « Le numéro de compte sélectionné ne permet pas d'amortissement ».
 *
 * Lancement : dev/test package=asset file=ModeUpdate
 */
class ModeUpdateTest extends AssetFixtureTest {

	private function eAssetWithoutPlan(string $accountLabel): Asset {

		$eAsset = new Asset([
			'createdBy' => $this->getUser(),
			'isGrant' => FALSE,
			'isExcess' => FALSE,
			'economicAmortization' => 0.0,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'accountLabel' => $accountLabel,
			'accountNumber' => mb_substr($accountLabel, 0, 4),
			'description' => 'Parking test changement de mode',
			'value' => 16993.27,
			'residualValue' => 0.0,
			'acquisitionDate' => '2025-01-01',
			'startDate' => '2025-01-01',
			'acquisitionVat' => FALSE,
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'economicDurationScale' => 'month',
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'fiscalDurationScale' => 'month',
			'status' => Asset::ONGOING,
		]);

		Asset::model()->insert($eAsset);

		return AssetLib::getById($eAsset['id']);

	}

	/** Le formulaire de modification, réduit à ce qui change : le compte et le mode économique. */
	private function buildLinear(Asset $eAsset, string $accountLabel): \FailWatch {

		\structure\Structure::getConnected()['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$fw = new \FailWatch();

		$eAsset->build(['accountNumber', 'accountLabel', 'economicMode'], [
			'accountNumber' => mb_substr($accountLabel, 0, 4),
			'accountLabel' => $accountLabel,
			'economicMode' => Asset::LINEAR,
		]);

		return $fw;

	}

	public function testWithoutBecomesLinearOnAnAmortizableAccount(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = $this->eAssetWithoutPlan('21120000');

		$fw = $this->buildLinear($eAsset, '21210000');

		$this->assertFalse(\structure\Structure::getConnected()['eFinancialYear']->isCashReceipts(), 'l\'exercice ouvert de la structure '.static::STRUCTURE.' est tenu en comptabilité complète');
		$this->assertTrue($fw->ok(), 'un aménagement amortissable reçoit un plan : '.$fw);
		$this->assertEquals(Asset::LINEAR, $eAsset['economicMode']);

	}

	public function testLandStaysWithoutPlan(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = $this->eAssetWithoutPlan('21120000');

		$fw = $this->buildLinear($eAsset, '21120000');

		$this->assertTrue($fw->has('Asset::economicMode.incompatible'), 'un terrain reste refusé : '.$fw);

	}

}
?>
