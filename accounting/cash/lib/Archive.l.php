<?php
namespace cash;

class ArchiveLib extends ArchiveCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['from', 'to'];
	}

	public static function create(Archive $e): void {

		$output = CsvLib::getExport($e['from'], $e['to'], \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($e['from'])->isCashReceipts());
		$csv = \util\CsvLib::toCsv($output);
		$csv = trim($csv);

		$e['csv'] = $csv;
		$e['sha256'] = hash('sha256', $csv);

		Archive::model()->beginTransaction();

			parent::create($e);

			\securing\SignatureLib::sign(\structure\Structure::getConnected(), \securing\Signature::CASH_ARCHIVE, $e['id'], self::getSignatureData($e));

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_ARCHIVE, $e);

		Archive::model()->commit();

	}

	/** La clôture de l'exercice produira-t-elle une archive de caisse ? */
	public static function hasForFinancialYear(\financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['startDate', 'endDate']);

		return Cash::model()
			->whereStatus(Cash::VALID)
			->whereDate('BETWEEN', new \Sql(Cash::model()->format($eFinancialYear['startDate']).' AND '.Cash::model()->format($eFinancialYear['endDate'])))
			->exists();

	}

	/**
	 * L'archive que la clôture produit, sur l'exercice entier. Une période sans aucune ligne validée n'en a pas :
	 * l'archive ne porterait que son en-tête.
	 */
	public static function createForFinancialYear(\financialYear\FinancialYear $eFinancialYear): void {

		if(self::hasForFinancialYear($eFinancialYear) === FALSE) {
			return;
		}

		$eArchive = new Archive();

		$fw = new \FailWatch();

		$eArchive->build(['from', 'to'], [
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
		], new \PropertyList(origin: 'closing'));

		$fw->validate();

		self::create($eArchive);

	}

	/**
	 * Ce que la signature couvre. L'empreinte se recalcule sur le fichier rangé, et non sur la colonne `sha256` :
	 * un fichier modifié avec son empreinte ne passerait pas autrement.
	 */
	public static function getSignatureData(Archive $e): array {

		$e->expects(['from', 'to', 'csv']);

		return [
			'from' => $e['from'],
			'to' => $e['to'],
			'sha256' => hash('sha256', $e['csv']),
		];

	}

	public static function getIntegrity(Archive $e): string {
		return \securing\SignatureControlLib::controlArchive(\structure\Structure::getConnected(), \securing\Signature::CASH_ARCHIVE, \securing\LogSetting::EVENT_CASH_ARCHIVE, $e['id'], self::getSignatureData($e));
	}

	/**
	 * Un constat d'altération se journalise quand l'archive est restituée, jamais quand elle est seulement affichée.
	 * Le journal est celui de la base connectée : la méthode suit getIntegrity(), qui connecte la base de la structure.
	 */
	public static function logIntegrity(Archive $e, string $integrity): void {

		if($integrity === \securing\Signature::ALTERED) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_ARCHIVE_INTEGRITY, $e);
		}

	}

	public static function buildZip(Archive $e, string $notice): string {

		// PharData n'écrit qu'un nom en .zip : l'archive prend un nom voisin de celui que tempnam() réserve,
		// et la réservation tient jusqu'à la fin de la requête pour qu'un téléchargement simultané ne le reprenne pas
		$base = tempnam(sys_get_temp_dir(), 'cash-archive');
		$file = $base.'.zip';

		// Le fichier porte les données en clair : il disparaît en fin de requête, même interrompue par le client
		// pendant la lecture ou par une exception pendant l'écriture
		register_shutdown_function(function() use($base, $file) {

			foreach([$base, $file] as $path) {
				if(is_file($path)) {
					unlink($path);
				}
			}

		});

		$umask = umask(0077);

		try {

			$archive = new \PharData($file);
			$archive->startBuffering();
			$archive->addFromString('archive-'.$e['id'].'.csv', $e['csv']);
			$archive->addFromString('notice.txt', $notice);
			$archive->stopBuffering();

			unset($archive);

		} finally {
			umask($umask);
		}

		return $file;

	}

	/**
	 * Une archive sans signature ni journal de création signé date d'avant la signature des archives : elle n'est
	 * plus restituée, la structure en recrée une signée sur la même période. Les lignes restent en base pour le support.
	 */
	public static function getList(): \Collection {

		$references = \securing\SignatureControlLib::getArchivesSigned(\structure\Structure::getConnected(), \securing\Signature::CASH_ARCHIVE, \securing\LogSetting::EVENT_CASH_ARCHIVE);

		return Archive::model()
			->select(Archive::getSelection())
			->whereId('IN', $references)
			->sort([
				'id' => SORT_DESC
			])
			->getCollection();

	}

}
?>
