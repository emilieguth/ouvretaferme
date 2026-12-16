<?php
namespace external;

/**
 * Un import refusé après sa première écriture (R-32). Une vente ne passe en livrée que si sa structure
 * a ses informations légales (`SaleLib::updatePreparationStatusCollection()`) : sans elles, le refus ne
 * tombe qu'une fois la vente, ses articles et ses règlements écrits.
 *
 * ⚠️ L'import annule alors par `rollBack()`, qui remet la pile du serveur à 0 quel que soit l'étage
 * (`framework/core/Module.php`) : la transaction du test et son décor sont défaits avec lui, la ville
 * légale effacée comprise. Le cas vérifie le code du refus, que plus aucune transaction n'est ouverte,
 * et qu'aucune vente ne porte le client du décor, défait lui aussi : une vente écrite hors de la
 * transaction de l'import le porterait encore. Le ticket, rangé dans la base de la structure, doit être
 * défait par la même annulation. D'où `CLOSED_BY_TEST`, et la classe à part (précédent :
 * `planning/test/TaskWeekNegative.t.php`).
 *
 * Lancement : dev/test package=external file=ImportRollBack
 */
class ImportRollBackTest extends ImportFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	public function testRefusedAfterWriting(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument([
			['14', 'Carotte Conservation', 29.705, 'kg', 104.03, 5.44, [1]],
		], ['total' => 104.03, 'tva' => 5.44, 'especes' => 104.03] + self::HEADER, files: 1);

		$this->assertTrue(DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure)['ready'], 'le ticket passe le contrôle par ses totaux');

		$eCustomer = $this->getCustomer();

		// La vente relit sa structure en base, la structure connectée garde la sienne en mémoire : seule la
		// livraison voit la ville effacée
		\structure\StructureLib::update(new \structure\Structure([
			'id' => $this->eStructure['id'],
			'legalCity' => NULL,
		]), ['legalCity']);

		$fw = new \FailWatch();

		try {

			ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 104.03]));

			$this->assertFail('une vente a été livrée par une structure sans informations légales');

		} catch(\FailAction $action) {
			// Le nom du refus n'a pas d'accesseur : une `FailAction` levée sans `FailWatch` ne se lit qu'à l'exécution
			$this->assertEquals('structure\Structure::notLegal', new \ReflectionProperty($action, 'fail')->getValue($action), 'refus inattendu');
		}

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertFalse(\selling\Sale::model()->inTransaction(), 'le refus n\'a pas défait l\'écriture');
		$this->assertEquals(0, \selling\Sale::model()->whereCustomer($eCustomer)->count(), 'la vente de l\'import refusé reste en base');

		// Le ticket vit dans la base de la structure, la vente dans la base commune : une seule transaction
		// les couvre, le serveur étant le même. Le ticket, écrit dans la transaction du test, est défait avec elle.
		$this->assertEquals(0, Document::model()->whereId($eDocument['id'])->count(), 'le refus n\'a pas défait le ticket de la base de structure');

	}

}
?>
