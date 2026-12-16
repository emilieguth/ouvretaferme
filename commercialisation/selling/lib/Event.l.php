<?php
namespace selling;

class EventLib extends EventCrud {

	use \ModuleDeferred;

	public static function deferred(): \Collection {

		return self::getCache('list', fn() => self::getAll());

	}

	public static function getAll(): \Collection {

		return \Cache::redis()->query('event-all', function() {

			return Event::model()
				->select(Event::getSelection())
				->getCollection(index: 'id');

		}, 3600);

	}

}
?>
