<?php
namespace media;

/**
 * Manages photos
 *
 */
class EditorLib extends MediaLib {

	public function clean(): bool {

		foreach(self::getCampaignContents() as $content) {

			$active = $this->getHashes($content);
			$this->activeMedias($active);

		}

		$cElement = \block\Block::model()
			->select('content')
			->whereContent('!=', NULL)
			->recordset()
			->getCollection();

		foreach($cElement as $eElement) {

			$active = $this->getHashes($eElement['content']);
			$this->activeMedias($active);

		}

		foreach(self::getObserverEditorContents() as $content) {
			$this->activeMedias($this->getHashes($content));
		}

		// Les notes et les sites vivent dans la base de chaque structure. Les bases se lisent sur le serveur, comme la
		// purge du journal (`securing/cron/clean`), et sans migration : le ménage ne lit que le contenu.
		\structure\StructureLib::keepConnection(function() {

			foreach(\structure\StructureLib::getDatabasesWithTable(\note\Note::model()->getTable()) as $structureId => $base) {

				\structure\StructureLib::connectDatabase(new \structure\Structure(['id' => $structureId]), migrate: FALSE);

				$cNote = \note\Note::model()
					->select('content')
					->whereContent('!=', NULL)
					->recordset()
					->getCollection();

				foreach($cNote as $eNote) {
					$this->activeMedias($this->getHashes($eNote['content']));
				}

			}

			foreach(\reference\WebsiteDomainLib::getStructureIds() as $structureId) {

				\structure\StructureLib::connectDatabase(new \structure\Structure(['id' => $structureId]), migrate: FALSE);

				$cWebpage = \website\Webpage::model()
					->select('content')
					->whereContent('!=', NULL)
					->recordset()
					->getCollection();

				foreach($cWebpage as $eWebpage) {
					$this->activeMedias($this->getHashes($eWebpage['content']));
				}

				$cNews = \website\News::model()
					->select('content')
					->whereContent('!=', NULL)
					->recordset()
					->getCollection();

				foreach($cNews as $eNews) {
					$this->activeMedias($this->getHashes($eNews['content']));
				}

				$cWebsite = \website\Website::model()
					->select('footer')
					->whereFooter('!=', NULL)
					->recordset()
					->getCollection();

				foreach($cWebsite as $eWebsite) {
					$this->activeMedias($this->getHashes($eWebsite['footer']));
				}

			}

		});

		return TRUE;

	}

	protected function getHashes(string $message) {

		$hashes = [];

		if(preg_match_all('/ xyz="([a-z0-9]+)"/si', $message, $matches) > 0) {
			$hashes = array_merge($hashes, $matches[1]);
		}

		return array_unique($hashes);

	}

}
?>
