<?php
namespace reference;

class WebsiteDesignLib extends WebsiteDesignCrud {

	public static function getAll(): \Collection {

		return \Cache::redis()->query('website-design-all', function() {

			return WebsiteDesign::model()
				->select('id', 'fqn', 'name', 'free')
				->sort(['name' => SORT_ASC])
				->getCollection(index: 'id');

		}, 3600);

	}

}
?>
