<?php
namespace company;

/**
 * La façade du classement (`ReaderLib`) : ce qu'un classement doit déclarer, et ce que deviennent ses
 * opérations et la file quand aucun ne l'est.
 *
 * Lancement : dev/test package=company file=Reader
 */
class ReaderTest extends \account\AccountingTest {

	public function tearDown(): void {

		self::getReaderProperty()->setValue(NULL, NULL);

		parent::tearDown();

	}

	private function getReader(): array {
		return array_fill_keys(ReaderLib::OPERATIONS, fn() => NULL);
	}

	public function testCheckRefusesAnIncompleteDeclaration(): void {

		$reader = $this->getReader();

		$this->assertEquals($reader, ReaderLib::check([$reader]));
		$this->assertEquals([], ReaderLib::check([]), 'aucun classement');

		$declarations = [
			'deux classements' => [$reader, $reader],
			'une opération inconnue' => [['autre' => fn() => NULL] + $reader],
			'une opération manquante' => [array_diff_key($reader, ['arbitrate' => TRUE])],
			'une opération qui n\'est pas une closure' => [['classify' => TRUE] + $reader],
		];

		foreach($declarations as $case => $declaration) {

			try {
				ReaderLib::check($declaration);
				$this->assertTrue(FALSE, $case);
			} catch(\Exception) {
				$this->assertTrue(TRUE, $case);
			}

		}

	}

	/**
	 * Sans classement déclaré, une lecture rend le vide, une écriture lève sous un code autre que 400, et
	 * aucune tâche ne naît : les articles restent en attente.
	 */
	public function testNoReaderDeclared(): void {

		self::getReaderProperty()->setValue(NULL, []);

		$this->assertFalse(ReaderLib::exists());

		try {
			ReaderLib::classify('premier', [], \Clock::timestamp() + 60);
			$this->assertTrue(FALSE, 'le classement lève');
		} catch(ReaderMissingException $exception) {
			$this->assertEquals(500, $exception->getCode(), 'une installation mal câblée, pas une donnée refusée');
		}

		$ranking = [
			['supplier' => 'premier', 'nature' => NatureLib::MOBILIER, 'confidence' => DictionaryItem::HIGH],
			['supplier' => 'second', 'nature' => NatureLib::QUINCAILLERIE, 'confidence' => DictionaryItem::HIGH],
		];

		$eDictionaryItem = new DictionaryItem([
			'ranking' => $ranking,
			'natureRemoved' => NULL,
		]);

		$this->assertEquals([], ReaderLib::getSuppliers(), 'aucun fournisseur');
		$this->assertEquals(['nature' => NULL, 'natures' => []], ReaderLib::arbitrate($eDictionaryItem), 'aucune nature des modèles');
		$this->assertFalse(ReaderLib::disagrees($ranking), 'aucun désaccord');
		$this->assertEquals('NULL', ReaderLib::arbitrateSql(), 'ni en SQL');

		$this->deleteTask();

		$eDictionaryItem = new DictionaryItem([
			'siren' => '9'.str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
			'direction' => DictionaryItem::IN,
			'itemKey' => 'article-'.random_int(0, 99999999),
			'itemName' => 'Article du décor',
			'sellerName' => 'Vendeur du décor',
			'status' => DictionaryItem::PENDING,
		]);

		// Sans build() : l'article naît de la réception d'une facture, que le test ne rejoue pas
		DictionaryItemLib::createIgnore($eDictionaryItem);

		DictionaryItemLib::push();

		$this->assertFalse($this->hasTask(), 'aucune tâche ne naît');
		$this->assertEquals(DictionaryItem::PENDING, DictionaryItem::model()->whereId($eDictionaryItem)->getValue('status'), 'l\'article attend');

		self::getReaderProperty()->setValue(NULL, $this->getReader());

		DictionaryItemLib::push();

		$this->assertTrue($this->hasTask(), 'contrôle du contrôle : avec un classement, la tâche naît');

	}

	/** Par le modèle : seule compte ici l'absence de la tâche du parc, que la transaction de la méthode rend telle quelle. */
	private function deleteTask(): void {

		\queue\Task::model()
			->whereReference(0)
			->whereAction(DictionaryItemLib::CLASSIFY)
			->whereElement(0)
			->delete();

	}

	private static function getReaderProperty(): \ReflectionProperty {
		return new \ReflectionProperty(ReaderLib::class, 'reader');
	}

	private function hasTask(): bool {

		return \queue\Task::model()
			->whereReference(0)
			->whereAction(DictionaryItemLib::CLASSIFY)
			->whereElement(0)
			->whereStatus(\queue\Task::PENDING)
			->exists();

	}

}
?>
