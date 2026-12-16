<?php
namespace financialYear;

/**
 * La route `financialYear/archives:doCreate` construit la liste des documents demandés, `documents[]`, comme une
 * propriété de l'archive (`Archive::properties()`). Le formulaire coche des cases, et une liste absente demande tout
 * ce que l'exercice peut archiver. Un texte à la place de la liste, ou un type de document inconnu, refuse l'envoi
 * sans rien créer.
 *
 * La page est exécutée pour de vrai (\Page::execute), sur janvier 2026 de F1.
 *
 * Lancement : dev/test package=financialYear file=ArchiveRoute
 */
class ArchiveRouteTest extends \account\AccountingTest {

	public function testDocumentsPosted(): void {

		$this->assertEquals([ArchiveSetting::FEC, ArchiveSetting::JOURNAL], $this->createArchive(['documents' => [ArchiveSetting::FEC, ArchiveSetting::JOURNAL]]), 'la liste cochée donne ses types');

	}

	public function testNoDocumentsAskForAll(): void {

		$this->assertEquals($this->getArchivable(), $this->createArchive([]), 'sans case cochée, l\'archive porte tout ce que l\'exercice peut archiver');

	}

	public function testInvalidDocumentsRefused(): void {

		$this->assertEquals(['Archive::documents.check'], $this->createArchive(['documents' => ArchiveSetting::FEC]), 'un texte à la place de la liste est refusé');
		$this->assertEquals(['Archive::documents.check'], $this->createArchive(['documents' => [ArchiveSetting::FEC, 'inconnu']]), 'un type inconnu est refusé');

	}

	/** Les types de documents que l'exercice peut archiver, triés. */
	private function getArchivable(): array {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$archivable = array_values(array_filter(ArchiveSetting::DOCUMENT_TYPES, fn(string $document) => $eFinancialYear->acceptArchive($document)));
		sort($archivable);

		return $archivable;

	}

	/**
	 * Les types de documents de l'archive que la route a créée, les refus de son FailWatch, ou ce qu'elle a levé
	 * d'autre. Un refus ne crée aucune archive.
	 */
	private function createArchive(array $documents): array|string {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$input = [
			'financialYear' => (string)$eFinancialYear['id'],
			'from' => '2026-01-01',
			'to' => '2026-01-31',
		] + $documents;

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		// StructureLib::load() lit REQUEST('structure'), la route lit POST()
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input + ['structure' => (string)static::STRUCTURE]];

		$archives = Archive::model()->count();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'financialYear/archives:doCreate'), new \stdClass());
			return 'aucune action';
		} catch(\RedirectAction) {
		} catch(\FailAction $action) {
			$this->assertEquals($archives, Archive::model()->count(), 'un envoi refusé ne crée aucune archive');
			return array_map(fn(array $fail) => $fail[1], $action->getFailWatch()->get());
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		$eArchive = Archive::model()
			->select('id')
			->sort(['id' => SORT_DESC])
			->get();

		$types = ArchiveDocument::model()
			->whereArchive($eArchive)
			->getColumn('type');

		sort($types);

		return $types;

	}

}
