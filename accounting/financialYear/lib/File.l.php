<?php
namespace financialYear;

/**
 * Les pièces que l'utilisateur dépose sur un exercice.
 *
 * À ne pas confondre avec DocumentLib, qui est un magasin de PDF *générés* par le
 * logiciel (bilan, balance, états financiers), avec son cycle de génération. Ici, rien n'est
 * produit : on reçoit un fichier tel qu'il arrive et on le rend tel qu'il a été déposé.
 *
 * L'entité existe parce que le besoin s'est présenté deux fois. La feuille de comptage de
 * l'inventaire avait été posée en deux colonnes sur FinancialYear ; le PV d'assemblée qui
 * justifiera l'affectation du résultat en aurait demandé deux de plus. Le tableau d'amortissement
 * de la banque, la déclaration de TVA et l'avis MSA — les trois pièces extérieures que réclament
 * les points « loan », « vat » et « social » de la clôture — attendent la même chose.
 */
class FileLib extends \financialYear\FileCrud {

	const TYPE_INVENTORY = 'inventory'; // Feuille de comptage jointe à l'inventaire des stocks
	const TYPE_ALLOCATION = 'allocation'; // PV d'assemblée qui a décidé l'affectation du résultat
	const TYPE_ACCOUNTING = 'accounting'; // Dossier comptable de l'exercice, remis par le cabinet
	const TYPE_SOCIAL = 'social'; // Avis d'appel annuel de la MSA
	const TYPE_LOAN = 'loan'; // Tableau d'amortissement de la banque, un par compte d'emprunt
	const TYPE_BANK = 'bank'; // Relevé bancaire au dernier jour de l'exercice, un par compte 512
	const TYPE_VAT = 'vat'; // Dernière déclaration de TVA de l'exercice, CA12A ou CA3
	const TYPE_ASSOCIATE_ACCOUNT = 'associateAccount'; // Relevé de compte courant reconnu par l'associé, un par compte 455
	const TYPE_DEPOSIT = 'deposit'; // Bail, contrat ou attestation du dépositaire, un par compte 275
	const TYPE_PAYROLL = 'payroll'; // Récapitulatif annuel de paie
	const TYPE_PLACEMENT = 'placement'; // Relevé de l'établissement au jour de clôture, un par compte de placement

	const MAX_SIZE = 10 * 1024 * 1024;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['financialYear', 'type', 'reference', 'name', 'content'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'content'];
	}

	/**
	 * Le contenu n'est jamais dans la sélection : il pèse jusqu'à dix mégaoctets et n'a rien à
	 * faire dans un écran qui ne fait qu'afficher le nom du fichier. Il se relit par getContent().
	 */
	public static function getSelection(): array {
		return ['id', 'financialYear', 'type', 'reference', 'name', 'createdAt'];
	}

	/**
	 * La pièce d'un type, et de la référence qui le précise quand il y en a une.
	 *
	 * La référence sert aux types qui vont par plusieurs sur un même exercice : un tableau
	 * d'amortissement par compte d'emprunt. Les autres la laissent vide, ce qui est bien une valeur
	 * et non une absence — un index unique MySQL ne contraint pas les NULL entre eux, et deux avis
	 * MSA auraient alors pu coexister sans que rien ne s'y oppose.
	 */
	public static function getByType(FinancialYear $eFinancialYear, string $type, string $reference = ''): File {

		if($eFinancialYear->empty()) {
			return new File();
		}

		return File::model()
			->select(self::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereType($type)
			->whereReference($reference)
			->get();

	}

	/**
	 * Toutes les pièces d'un type, indexées par leur référence.
	 *
	 * Un exercice peut porter neuf emprunts : les lire une par une ferait neuf requêtes pour une
	 * seule liste affichée.
	 */
	public static function getByTypeAll(FinancialYear $eFinancialYear, string $type): \Collection {

		if($eFinancialYear->empty()) {
			return new \Collection();
		}

		return File::model()
			->select(self::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereType($type)
			->getCollection(index: 'reference');

	}

	public static function getContent(File $eFile): ?string {

		if($eFile->empty()) {
			return NULL;
		}

		return File::model()
			->select('content')
			->whereId($eFile)
			->get()['content'] ?? NULL;

	}

	/**
	 * Dépose une pièce, en remplaçant celle qui portait déjà ce type : UNIQUE(financialYear, type)
	 * ne laisse qu'un fichier par nature, et redéposer est le geste normal, pas une erreur.
	 */
	public static function store(FinancialYear $eFinancialYear, string $type, array $file, string $reference = ''): void {

		if(empty($file['tmp_name']) or is_uploaded_file($file['tmp_name']) === FALSE) {
			throw new \FailAction('File::fileInvalid');
		}

		if(($file['size'] ?? 0) > self::MAX_SIZE) {
			throw new \FailAction('File::fileTooBig');
		}

		self::save(
			$eFinancialYear,
			$type,
			basename($file['name'] ?? $type),
			file_get_contents($file['tmp_name']),
			$reference
		);

	}

	/**
	 * Enregistre la pièce, en remplaçant celle du même type si elle existe.
	 *
	 * Séparé de store() pour être atteignable sans requête HTTP : store() exige is_uploaded_file(),
	 * qui ne peut être vrai hors d'un envoi réel, et le défaut vivait ici — dans le remplacement,
	 * jamais couvert de ce fait.
	 */
	public static function save(FinancialYear $eFinancialYear, string $type, string $name, string $content, string $reference = ''): void {

		$eFile = self::getByType($eFinancialYear, $type, $reference);

		if($eFile->exists()) {

			$eFile['name'] = $name;
			$eFile['content'] = $content;

			self::update($eFile, ['name', 'content']);

		} else {

			$eFile = new File([
				'financialYear' => $eFinancialYear,
				'type' => $type,
				'reference' => $reference,
				'name' => $name,
				'content' => $content,
			]);

			self::create($eFile);

		}

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FILE_STORE, [
			'financialYear' => $eFinancialYear,
			'type' => $type,
			'reference' => $reference,
			'name' => $name,
		]);

	}

	public static function deleteByType(FinancialYear $eFinancialYear, string $type, string $reference = ''): void {

		$eFile = self::getByType($eFinancialYear, $type, $reference);

		if($eFile->exists()) {

			self::delete($eFile);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FILE_DELETE, [
				'financialYear' => $eFinancialYear,
				'type' => $type,
				'reference' => $reference,
			]);

		}

	}

}
?>
