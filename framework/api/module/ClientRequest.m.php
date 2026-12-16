<?php
namespace api;

abstract class ClientRequestElement extends \Element {

	use \FilterElement;

	private static ?ClientRequestModel $model = NULL;

	const WAITING = 'waiting';
	const ACCEPTED = 'accepted';
	const REFUSED = 'refused';

	public static function getSelection(): array {
		return ClientRequest::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ClientRequestModel {
		if(self::$model === NULL) {
			self::$model = new ClientRequestModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ClientRequest::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ClientRequestModel extends \ModuleModel {

	protected string $module = 'api\ClientRequest';
	protected string $package = 'api';
	protected string $table = 'apiClientRequest';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'organization' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'appName' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'cast' => 'string'],
			'description' => ['text16', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'website' => ['url', 'cast' => 'string'],
			'privacyUrl' => ['url', 'cast' => 'string'],
			'redirectUris' => ['json', 'cast' => 'array'],
			'status' => ['enum', [\api\ClientRequest::WAITING, \api\ClientRequest::ACCEPTED, \api\ClientRequest::REFUSED], 'cast' => 'enum'],
			'client' => ['element32', 'api\Client', 'null' => TRUE, 'cast' => 'element'],
			'statusBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'statusAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'requesterSentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'teamSentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'requesterReadAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'teamReadAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'user', 'organization', 'appName', 'description', 'website', 'privacyUrl', 'redirectUris', 'status', 'client', 'statusBy', 'statusAt', 'requesterSentAt', 'teamSentAt', 'requesterReadAt', 'teamReadAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'user' => 'user\User',
			'client' => 'api\Client',
			'statusBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['user'],
			['status'],
			['client']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'redirectUris' :
				return [];

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'redirectUris' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'redirectUris' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ClientRequestModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ClientRequestModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ClientRequestModel {
		return $this->where('id', ...$data);
	}

	public function whereUser(...$data): ClientRequestModel {
		return $this->where('user', ...$data);
	}

	public function whereOrganization(...$data): ClientRequestModel {
		return $this->where('organization', ...$data);
	}

	public function whereAppName(...$data): ClientRequestModel {
		return $this->where('appName', ...$data);
	}

	public function whereDescription(...$data): ClientRequestModel {
		return $this->where('description', ...$data);
	}

	public function whereWebsite(...$data): ClientRequestModel {
		return $this->where('website', ...$data);
	}

	public function wherePrivacyUrl(...$data): ClientRequestModel {
		return $this->where('privacyUrl', ...$data);
	}

	public function whereRedirectUris(...$data): ClientRequestModel {
		return $this->where('redirectUris', ...$data);
	}

	public function whereStatus(...$data): ClientRequestModel {
		return $this->where('status', ...$data);
	}

	public function whereClient(...$data): ClientRequestModel {
		return $this->where('client', ...$data);
	}

	public function whereStatusBy(...$data): ClientRequestModel {
		return $this->where('statusBy', ...$data);
	}

	public function whereStatusAt(...$data): ClientRequestModel {
		return $this->where('statusAt', ...$data);
	}

	public function whereRequesterSentAt(...$data): ClientRequestModel {
		return $this->where('requesterSentAt', ...$data);
	}

	public function whereTeamSentAt(...$data): ClientRequestModel {
		return $this->where('teamSentAt', ...$data);
	}

	public function whereRequesterReadAt(...$data): ClientRequestModel {
		return $this->where('requesterReadAt', ...$data);
	}

	public function whereTeamReadAt(...$data): ClientRequestModel {
		return $this->where('teamReadAt', ...$data);
	}

	public function whereCreatedAt(...$data): ClientRequestModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ClientRequestCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ClientRequest {

		$e = new ClientRequest();

		if(empty($id)) {
			ClientRequest::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ClientRequest::getSelection();
		}

		if(ClientRequest::model()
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
			$properties = ClientRequest::getSelection();
		}

		if($sort !== NULL) {
			ClientRequest::model()->sort($sort);
		}

		return ClientRequest::model()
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

	public static function getNewElement(array $properties = []): ClientRequest {

		return new ClientRequest($properties);

	}

	public static function create(ClientRequest $e): void {

		ClientRequest::model()->insert($e);

	}

	public static function update(ClientRequest $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ClientRequest::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ClientRequest $e, array $properties): void {

		self::$affected = ClientRequest::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ClientRequest $e): void {

		$e->expects(['id']);

		self::$affected = ClientRequest::model()->delete($e);

	}

}


class ClientRequestPage extends \ModulePage {

	protected string $module = 'api\ClientRequest';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ClientRequestLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ClientRequestLib::getPropertiesUpdate()
		);
	}

}
?>