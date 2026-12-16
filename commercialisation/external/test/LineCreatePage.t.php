<?php
namespace external;

/**
 * « Ajouter un article » (R-08) ouvre son formulaire sur tout document, et pas seulement sur un ticket de
 * balance : le formulaire lit le numéro d'article de la ligne neuve pour savoir s'il le propose.
 *
 * Lancement : dev/test package=external file=LineCreatePage
 */
class LineCreatePageTest extends ImportFixtureTest {

	public function testCreateOpensOnEveryDocument(): void {

		$this->setClock(self::NOW);

		foreach([Document::BALANCE, Document::INVOICE, Document::RECEIPT, Document::OTHER] as $type) {

			$eDocument = ($type === Document::BALANCE) ? $this->createDocument() : $this->createTyped($type, 'F-'.$type, '2026-11-29');

			foreach([FALSE, TRUE] as $remainder) {

				// Ce que la page `line:create` prépare, puis ce que sa vue en rend
				$eLine = LineLib::getCreateElement($eDocument);
				$eLine['cUnit'] = \product\UnitLib::getByStructure($this->eStructure);
				$eLine['remainder'] = $remainder;

				if($remainder) {
					LineLib::fillRemainder($eLine);
				}

				$this->assertTrue($eLine->offsetExists('number') and $eLine['number'] === NULL, $type.' : la ligne neuve dit qu\'elle n\'a pas de numéro d\'article');
				$this->assertEquals('panel-line-create', new LineUi()->create($eLine)->id, $type.' : le formulaire de l\'article se rend');

			}

		}

	}

}
?>
