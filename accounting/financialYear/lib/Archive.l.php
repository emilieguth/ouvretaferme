<?php
namespace financialYear;

Class ArchiveLib extends ArchiveCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {

		return ['financialYear', 'from', 'to', 'documents'];

	}

	/**
	 * Les documents demandés se lisent dans `documents`, que le formulaire poste et que `Archive::properties()`
	 * contrôle. Sans liste, l'archive porte tout ce que l'exercice peut archiver. Une liste posée par l'appelant est
	 * prise telle quelle, livres annuels compris, qu'un formulaire ne peut pas demander.
	 *
	 * L'exercice est verrouillé avant l'archive et ses documents, comme ImportLib::withdraw() le verrouille avant de
	 * relire les archives : une archive commencée ferme le retrait, qui attend qu'elle soit validée, et un retrait
	 * commencé fait attendre l'archive, dont les documents ne lisent alors plus les lignes retirées. Le verrou est
	 * le seul que la création prend avant ses écritures, donc aucun ordre ne peut se croiser avec celui du retrait.
	 */
	public static function create(Archive $e): void {

		$e['documents'] ??= ArchiveSetting::DOCUMENT_TYPES;

		Archive::model()->beginTransaction();

			FinancialYear::model()
				->select('id')
				->whereId($e['financialYear'])
				->getForUpdate();

			parent::create($e);
			self::createDocuments($e, $e['documents']);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ARCHIVE_GENERATION, $e);

		Archive::model()->commit();

	}

	public static function getByFinancialYear(FinancialYear $eFinancialYear): \Collection {

		return Archive::model()
			->select(Archive::getSelection() + ['cDocument' => ArchiveDocument::model()
				->select(ArchiveDocumentElement::getSelection())
				->delegateCollection('archive', propertyParent: 'id')
			])
			->whereFinancialYear($eFinancialYear)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	private static function createDocuments(Archive $eArchive, array $documents): void {

		foreach($documents as $document) {

			if($eArchive['financialYear']->acceptArchive($document) === FALSE) {
				continue;
			}

			$eArchiveDocument = new ArchiveDocument([
				'type' => $document,
				'archive' => $eArchive,
			]);

			ArchiveDocumentLib::create($eArchiveDocument);

		}

	}


}
