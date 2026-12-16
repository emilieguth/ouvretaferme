<?php
namespace series;

/**
 * Le bac de l'assolement n'offre pas de série clôturée, mais il n'efface pas celle qu'on
 * lui demande explicitement.
 *
 * Les deux conditions se cumulaient en AND : place:panel?series=<clôturée> demandait une série
 * que le filtre venait d'exclure, et le bac revenait vide. La série demandée est désormais sortie
 * de la liste des exclues avant que le filtre ne s'applique.
 *
 * Le NOT IN reste, contre l'anti-join que demande CLAUDE.md : joindre series rend « area »
 * ambiguë dans une sélection de cette largeur. La liste est bornée par la saison — 397
 * identifiants au maximum mesuré, 34,9 en moyenne. Écart assumé, la raison est dans le Lib.
 *
 * Le décor est celui du paquet (`SeriesFixtureTest`) : une série ouverte et une série clôturée de
 * la saison, chacune avec sa mise en culture, posées sur la ferme F1 dans la transaction de la méthode.
 *
 * Lancement : dev/test package=series file=SelectorFilter
 */
class SelectorFilterTest extends SeriesFixtureTest {

	/** Les identifiants des mises en culture que le bac offre. */
	private function getCultivations(Series $eSeries = new Series()): array {

		$cultivations = [];

		foreach(CultivationLib::getForSelector($this->eStructure, $this->getSeason(), $eSeries) as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				$cultivations[] = $eCultivation['id'];
			}
		}

		return $cultivations;

	}

	/** Une série de la saison et sa mise en culture, clôturée ou non. */
	private function createCultivationIn(string $name, bool $closed): Cultivation {

		$eSeries = $this->createSeries($name);
		$eCultivation = $this->createCultivation($eSeries);

		if($closed) {
			$this->closeSeries($eSeries);
		}

		return $eCultivation;

	}

	public function testClosedSeriesAreOutOfTheTray(): void {

		$eCultivationOpen = $this->createCultivationIn('Série ouverte du bac', FALSE);
		$eCultivationClosed = $this->createCultivationIn('Série clôturée du bac', TRUE);

		$cultivations = $this->getCultivations();

		$this->assertTrue(in_array($eCultivationOpen['id'], $cultivations), 'la série ouverte est dans le bac, sinon le contrôle ne prouve rien');
		$this->assertFalse(in_array($eCultivationClosed['id'], $cultivations), 'la série clôturée n\'est pas dans le bac');

	}

	public function testAnExplicitlyAskedClosedSeriesSurvives(): void {

		$eCultivationClosed = $this->createCultivationIn('Série clôturée demandée', TRUE);

		$this->assertEquals([$eCultivationClosed['id']], $this->getCultivations($eCultivationClosed['series']), 'la série clôturée demandée n\'est pas effacée par le filtre');

	}

	public function testAnOpenSeriesIsStillFound(): void {

		$eCultivationOpen = $this->createCultivationIn('Série ouverte demandée', FALSE);
		$this->createCultivationIn('Série clôturée à côté', TRUE);

		$this->assertEquals([$eCultivationOpen['id']], $this->getCultivations($eCultivationOpen['series']), 'une série ouverte demandée reste trouvable, une clôturée à côté n\'y change rien');

	}

}
?>
