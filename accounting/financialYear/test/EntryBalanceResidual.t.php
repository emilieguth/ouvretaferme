<?php
namespace financialYear;

/**
 * Un bien à valeur résiduelle repris au bilan d'entrée qui suit un livre des recettes étale ce qui lui reste sur la
 * durée restante (AssetLib::updateEntryBalance()). Le plan comptable reprend la valeur retenue moins la résiduelle
 * (BOI-BIC-AMT-10-30-20 § 10), le plan fiscal la valeur retenue, qui est la valeur nette comptable de la reprise
 * quand elle est la proposée comme quand elle est la valeur de réalisation plus basse (article 38 sexdecies L, III),
 * et que l'article 38 sexdecies M de l'annexe III au CGI amortit sur la durée restante. L'écart passe en
 * dérogatoire sur les seuls exercices au réel (§ 20).
 *
 * Le pulvérisateur vaut 12 000, résiduelle 3 000, sur 60 mois, mis en service le 01/06 de Y − 2 : à l'ouverture au
 * 01/01 de Y + 1, il a couru 31 mois et il en reste 29. Il entre à 12 000 × 29 ÷ 60 = 5 800, cumul repris 6 200.
 * - comptable : 2 800 × 12 ÷ 29 = 1 158,62 deux années, puis le solde 2 800 − 2 317,24 = 482,76 ;
 * - fiscal : 5 800 × 12 ÷ 29 = 2 400 deux années, puis 1 000 ;
 * - dérogatoire au réel : 1 241,38, 1 241,38 et 517,24, soit les 3 000 de la résiduelle ; 0 au micro-BA.
 * Avant le correctif, le plan comptable gardait le taux des 60 mois sur 9 000 : 1 800 puis 1 000.
 *
 * Décor à des années lointaines sur F5, la transaction du harnais annulée après chaque méthode.
 *
 * Lancement : dev/test package=financialYear file=EntryBalanceResidual
 */
class EntryBalanceResidualTest extends EntryBalanceBookFixtureTest {

	/**
	 * Le pulvérisateur dans chaque régime : au réel, à côté d'un second retenu à 4 000, sous sa valeur proposée et
	 * au-dessus de sa résiduelle ; au micro-BA, à côté d'un second sur 33 mois d'usage, qui entre à
	 * 12 000 × 2 ÷ 33 = 727,27, sa résiduelle ramenée à cette valeur, et qui n'a donc rien à étaler. Un matériel sans
	 * résiduelle ne prend aucune révision. Après une compta complète, aucun bien ne se reprend.
	 */
	public function testSpreadOverRemaining(): void {

		$this->setAdminOnline();

		$year = 1990;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			foreach([FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::MICRO_BA] as $taxSystem) {

				$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').', vers '.$taxSystem;
				$isMicro = ($taxSystem === FinancialYear::MICRO_BA);

				[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears($year);

				// Sans build() : le cas veut l'exercice précédent dans le mode du parcours et le suivant dans le régime
				// demandé, ce que l'écran des paramètres ne change pas une fois l'exercice créé.
				FinancialYear::model()->update($eFinancialYearPrevious, ['accountingMode' => $accountingMode]);
				FinancialYear::model()->update($eFinancialYearNext, ['taxSystem' => $taxSystem]);
				$eFinancialYearPrevious['accountingMode'] = $accountingMode;
				$eFinancialYearNext['taxSystem'] = $taxSystem;

				FinancialYearLib::deleteCache($this->eStructure);

				if($hasVat) {
					$this->setHasVat($eFinancialYearPrevious);
					$this->setHasVat($eFinancialYearNext);
				}

				$eAssetMachine = $this->createAsset('2154', 50000.00, ($year - 4).'-01-01');
				$eAssetSprayer = $this->createAsset('2154', 12000.00, ($year - 2).'-06-01', residualValue: 3000.00);
				$eAssetSprayerOther = $this->createAsset('2154', 12000.00, ($year - 2).'-06-01', residualValue: 3000.00);

				$this->setClock($year.'-12-10 12:00:00');

				$this->closePreviousYear($eFinancialYearPrevious);

				$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

				if($accountingMode === FinancialYear::ACCOUNTING) {

					$cOperationAsset = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_ASSET and $eOperation['entryKey'] !== NULL);

					$this->assertEquals(0, $cOperationAsset->count(), $label.' : après une compta complète, aucun bien ne se reprend');

					$year += 2;
					continue;

				}

				$input = $this->getBankInput($cOperation);
				$input['duration'] = [];

				// Les biens des tours précédents restent à reprendre, la reprise n'écrivant aucune dotation.
				foreach($cOperation as $eOperation) {
					if($eOperation['entryRule'] === EntryBalanceLib::RULE_ASSET and $eOperation['entryKey'] !== NULL) {
						$input['duration'][$eOperation['entryKey']] = '180';
					}
				}

				$eOperationMachine = $this->findByAsset($cOperation, $eAssetMachine);
				$eOperationSprayer = $this->findByAsset($cOperation, $eAssetSprayer);
				$eOperationSprayerOther = $this->findByAsset($cOperation, $eAssetSprayerOther);

				// Au réel la durée restante se saisit, au micro-BA la durée d'usage.
				$input['duration'][$eOperationMachine['entryKey']] = $isMicro ? '240' : '180';
				$input['duration'][$eOperationSprayer['entryKey']] = $isMicro ? '60' : '29';
				$input['duration'][$eOperationSprayerOther['entryKey']] = $isMicro ? '33' : '29';

				if($isMicro === FALSE) {
					$input['amount'][$eOperationSprayerOther['entryKey']] = '4000';
				}

				$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);

				$this->assertEquals(
					[5800.00, $isMicro ? 727.27 : 4000.00, 37500.00],
					[$corrections[$eOperationSprayer['entryKey']]['amount'], $corrections[$eOperationSprayerOther['entryKey']]['amount'], $corrections[$eOperationMachine['entryKey']]['amount']],
					$label.' : les valeurs retenues'
				);

				$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

				$start = ($year + 1).'-01-01';

				// Le pulvérisateur étale 2 800 au comptable et 5 800 au fiscal sur les 29 mois restants.
				$eAssetSprayerResumed = \asset\AssetLib::getById($eAssetSprayer['id']);

				$this->assertEquals([[\asset\Revision::VALUE, $start, 2800.00]], $this->getRevisions($eAssetSprayer), $label.' : une révision de valeur au premier jour, de base 9 000 − 6 200');
				$this->assertTrue($eAssetSprayerResumed['isExcess'], $label.' : la résiduelle ouvre le dérogatoire');

				$this->assertEquals(
					[
						[1158.62, 1158.62, 482.76],
						[2400.00, 2400.00, 1000.00],
						$isMicro ? [0.0, 0.0, 0.0] : [1241.38, 1241.38, 517.24],
					],
					$this->getPlan($eAssetSprayerResumed),
					$label.' : le plan comptable, le plan fiscal et le dérogatoire sur la durée restante'
				);

				$eAssetSprayerOtherResumed = \asset\AssetLib::getById($eAssetSprayerOther['id']);

				if($isMicro) {

					// Retenu à sa résiduelle ramenée : rien à étaler, donc aucune révision.
					[$economic, , $excess] = $this->getPlan($eAssetSprayerOtherResumed);

					$this->assertEquals(
						[727.27, [], 0.0, TRUE, 0.0],
						[$eAssetSprayerOtherResumed['residualValue'], $this->getRevisions($eAssetSprayerOther), array_sum($economic), $eAssetSprayerOtherResumed['isExcess'], array_sum($excess)],
						$label.' : sur 33 mois, la résiduelle ramenée à 727,27, aucune révision, aucun amortissement comptable ni dérogatoire'
					);

				} else {

					// Retenu à 4 000, sa valeur de réalisation : la révision existait déjà, sa base est 9 000 − 8 000 au
					// comptable, et le fiscal amortit les 4 000 sur 29 mois.
					[$economic, $fiscal] = $this->getPlan($eAssetSprayerOtherResumed);

					$this->assertEquals(
						[[[\asset\Revision::VALUE, $start, 1000.00]], [413.79, 413.79, 172.42], [1655.17, 1655.17, 689.66]],
						[$this->getRevisions($eAssetSprayerOther), $economic, $fiscal],
						$label.' : retenu à 4 000, une seule révision, 1 000 étalés sur 29 mois au comptable et 4 000 au fiscal'
					);

				}

				// Sans résiduelle, le taux de la durée totale épuise déjà la valeur retenue sur la durée restante.
				$eAssetMachineResumed = \asset\AssetLib::getById($eAssetMachine['id']);
				[$economic] = $this->getPlan($eAssetMachineResumed);

				$this->assertEquals(
					[[], FALSE, 2500.00],
					[$this->getRevisions($eAssetMachine), $eAssetMachineResumed['isExcess'], $economic[0]],
					$label.' : le matériel sans résiduelle, sans révision ni dérogatoire, 50 000 ÷ 20 par an'
				);

				$year += 2;

			}

		});

	}

	private function getRevisions(\asset\Asset $eAsset): array {

		$cRevision = \asset\Revision::model()
			->select(['type', 'date', 'amortizableBase'])
			->whereAsset($eAsset)
			->getCollection();

		$revisions = [];

		foreach($cRevision as $eRevision) {
			$revisions[] = [$eRevision['type'], $eRevision['date'], $eRevision['amortizableBase']];
		}

		return $revisions;

	}

	/**
	 * Les dotations du plan par exercice, à partir de l'exercice ouvert : comptables, fiscales, dérogatoires. Une
	 * fiche sans dérogatoire n'a qu'un plan, et computeTheoricTable() ne pose l'écart que lorsque les deux plans
	 * diffèrent sur l'exercice.
	 */
	private function getPlan(\asset\Asset $eAsset): array {

		$economic = [];
		$fiscal = [];
		$excess = [];

		foreach(\asset\AmortizationLib::computeTable($eAsset) as $period) {
			$economic[] = (float)$period['amortizationValue'];
			$fiscal[] = (float)($period['fiscalAmortizationValue'] ?? $period['amortizationValue']);
			$excess[] = (float)($period['excessDotation'] ?? 0.0);
		}

		return [$economic, $fiscal, $excess];

	}

}
?>
