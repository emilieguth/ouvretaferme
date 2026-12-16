<?php
namespace asset;

/**
 * Le fichier CSV d'où sont sorties les fiches d'immobilisation.
 *
 * L'import n'en laissait aucune trace : le fichier passait par le cache le temps de la
 * prévisualisation, puis disparaissait. Impossible ensuite de savoir ce qui avait été déposé, ni de
 * rejouer un import dont on découvre après coup qu'il a mal tourné — et le cas s'est présenté, une
 * déduplication écartant silencieusement les lignes strictement identiques, deux immobilisations
 * réelles perdues sans que rien ne l'indique. Reconstituer a demandé le dossier du cabinet.
 *
 * On garde donc le fichier tel qu'il est arrivé, avant tout traitement. Plusieurs imports par
 * exercice sont possibles, la structure pouvant reprendre son parc en plusieurs fois.
 */
class ImportLib extends \asset\ImportCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['financialYear', 'name', 'content', 'assets'];
	}

	/**
	 * Le contenu n'est jamais dans la sélection : il pèse jusqu'à un mégaoctet et n'a rien à faire
	 * dans un écran qui n'affiche qu'un nom de fichier et une date. Il se relit par getContent().
	 */
	public static function getSelection(): array {
		return ['id', 'financialYear', 'name', 'assets', 'createdAt', 'createdBy'];
	}

	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		if($eFinancialYear->empty()) {
			return new \Collection();
		}

		return Import::model()
			->select(self::getSelection())
			->whereFinancialYear($eFinancialYear)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	public static function getContent(Import $eImport): ?string {

		if($eImport->exists() === FALSE) {
			return NULL;
		}

		return Import::model()
			->select(['content'])
			->whereId($eImport['id'])
			->get()['content'] ?? NULL;

	}

	/**
	 * Archive le fichier qui vient de produire des fiches.
	 *
	 * Jamais bloquant : un import réussi ne doit pas échouer parce que son archivage a échoué. Les
	 * fiches sont déjà en base à ce moment-là, et les perdre pour cette raison serait un remède pire
	 * que le mal.
	 */
	public static function archive(\financialYear\FinancialYear $eFinancialYear, string $name, string $content, int $assets): void {

		if($content === '') {
			return;
		}

		$e = new Import([
			'financialYear' => $eFinancialYear,
			'name' => mb_substr($name, 0, 255),
			'content' => $content,
			'assets' => $assets,
		]);

		self::create($e);

	}

}
?>
