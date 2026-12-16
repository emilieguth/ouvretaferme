<?php
namespace mail;

abstract class AttachmentElement extends \Element {

	use \FilterElement;

	private static ?AttachmentModel $model = NULL;

	public static function getSelection(): array {
		return Attachment::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AttachmentModel {
		if(self::$model === NULL) {
			self::$model = new AttachmentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Attachment::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AttachmentModel extends \ModuleModel {

	protected string $module = 'mail\Attachment';
	protected string $package = 'mail';
	protected string $table = 'mailAttachment';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 255, 'cast' => 'string'],
			'type' => ['text8', 'min' => 1, 'max' => 100, 'charset' => 'ascii', 'cast' => 'string'],
			'content' => ['binary32', 'cast' => 'binary'],
			'upload' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'name', 'type', 'content', 'upload', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
		];

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'upload' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): AttachmentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AttachmentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AttachmentModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): AttachmentModel {
		return $this->where('structure', ...$data);
	}

	public function whereName(...$data): AttachmentModel {
		return $this->where('name', ...$data);
	}

	public function whereType(...$data): AttachmentModel {
		return $this->where('type', ...$data);
	}

	public function whereContent(...$data): AttachmentModel {
		return $this->where('content', ...$data);
	}

	public function whereUpload(...$data): AttachmentModel {
		return $this->where('upload', ...$data);
	}

	public function whereCreatedAt(...$data): AttachmentModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class AttachmentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Attachment {

		$e = new Attachment();

		if(empty($id)) {
			Attachment::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Attachment::getSelection();
		}

		if(Attachment::model()
			->select($properties)
			->whereId($id)
			->get($e) === FALSE) {
				$e->setGhost($id);
		}

		return $e;

	}

	public static function getByIds(mixed $ids, array $properties = [], mixed $sort = NULL, mixed $index = NULL): \Collection {

		if(empty($ids)) {
			return new \Collection();
		}

		if($properties === []) {
			$properties = Attachment::getSelection();
		}

		if($sort !== NULL) {
			Attachment::model()->sort($sort);
		}

		return Attachment::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): Attachment {

		return new Attachment($properties);

	}

	public static function create(Attachment $e): void {

		Attachment::model()->insert($e);

	}

	public static function update(Attachment $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Attachment::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Attachment $e, array $properties): void {

		self::$affected = Attachment::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Attachment $e): void {

		$e->expects(['id']);

		self::$affected = Attachment::model()->delete($e);

	}

}


class AttachmentPage extends \ModulePage {

	protected string $module = 'mail\Attachment';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AttachmentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AttachmentLib::getPropertiesUpdate()
		);
	}

}
?>