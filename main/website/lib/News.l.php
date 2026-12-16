<?php
namespace website;

class NewsLib extends NewsCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return self::getPropertiesWrite();
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return self::getPropertiesWrite();
	}

	public static function getPropertiesWrite(): array {
		return ['title', 'content', 'publishedAt'];
	}

	public static function getByWebsite(Website $eWebsite, int $page = 0, ?int $limit = NULL, bool $onlyPublished = TRUE): array {

		if($onlyPublished) {

			News::model()
				->whereStatus(News::READY)
				->where(new \Sql('NOW() >= publishedAt'));

		}

		return [News::model()
			->select(News::getSelection())
			->option('count')
			->whereWebsite($eWebsite)
			->sort(['publishedAt' => SORT_DESC])
			->getCollection($page * $limit, $limit), News::model()->found()];

	}

	/**
	 * L'accueil et le tableau de bord de toute structure lisent le blog dans la base de sa structure, sans la migrer :
	 * la lecture ne décide pas d'une migration pour une autre structure que celle de l'écran. Une démo ou une
	 * installation neuve n'a pas cette base, et n'a donc pas de blog. Une installation qui ne nomme pas
	 * la structure du blog (`WebsiteSetting::BLOG_STRUCTURE` à NULL) n'en a pas non plus.
	 */
	public static function getLastForBlog(int $limit = 5): \Collection {

		if(WebsiteSetting::BLOG_STRUCTURE === NULL) {
			return new \Collection();
		}

		$eStructure = new \structure\Structure(['id' => WebsiteSetting::BLOG_STRUCTURE]);

		$base = \structure\StructureSetting::getDatabaseName($eStructure);

		if(
			\data\SchemaLib::hasDatabase($base) === FALSE or
			\data\SchemaLib::hasTable($base, News::model()->getTable()) === FALSE
		) {
			return new \Collection();
		}

		return \structure\StructureLib::keepConnection(function() use($eStructure, $limit) {

			\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

			return News::model()
				->select(News::getSelection())
				->whereStatus(News::READY)
				->where('NOW() >= publishedAt')
				->sort(['publishedAt' => SORT_DESC])
				->getCollection(0, $limit);

		});

	}

	public static function create(News $e): void {

		$e->expects([
			'website' => ['structure']
		]);

		$e['structure'] = $e['website']['structure'];

		News::model()->insert($e);

	}

}
?>
