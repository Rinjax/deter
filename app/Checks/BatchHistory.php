<?php

namespace App\Checks;

use App\Models\Device;
use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the checks can look up about the devices in one batch: the devices themselves and
 * their earlier readings and health reports. Each lookup is one query for the whole
 * batch, run the first time a check asks and then kept, so a batch whose checks need no
 * history runs no queries for it.
 *
 * The ingest jobs store a batch before checking it, so the batch's own rows are already
 * in the tables. "Earlier" therefore means before the message's own `ts`, which also
 * leaves out a newer message from the same batch.
 */
final class BatchHistory
{
    /** @var Collection<int, Device>|null */
    private ?Collection $devices = null;

    /** @var array<string, Collection<int, Device>> Keyed by "relation:limit": devices with that relation loaded. */
    private array $loaded = [];

    /**
     * @param  list<IncomingMessage>  $messages
     */
    public function __construct(private readonly array $messages) {}

    public function device(int $deviceId): ?Device
    {
        $this->devices ??= Device::query()->findMany($this->deviceIds())->keyBy('id');

        return $this->devices->get($deviceId);
    }

    /**
     * The device's last $limit rows of a relation from before the message, newest first.
     *
     * @param  'readings'|'healthReports'  $relation
     * @param  'recorded_at'|'reported_at'  $timeColumn
     * @return Collection<int, Model>
     */
    public function before(IncomingMessage $message, string $relation, string $timeColumn, int $limit): Collection
    {
        $devices = $this->loaded["{$relation}:{$limit}"] ??= $this->load($relation, $timeColumn, $limit);

        $before = $message->occurredAt->startOfSecond();

        /** @var Collection<int, Model> $rows */
        $rows = $devices->get($message->deviceId)?->getRelation($relation) ?? new Collection;

        return $rows->filter(fn (Model $row) => $row->{$timeColumn} < $before)->take($limit)->values();
    }

    /**
     * One query for every device in the batch. It loads $limit rows per device, plus one
     * for each of that device's messages in the batch: the batch's own rows can be among
     * the newest, and are filtered out afterwards.
     *
     * @return Collection<int, Device>
     */
    private function load(string $relation, string $timeColumn, int $limit): Collection
    {
        // find the batch's greatest ts, any records in the db after this cant be before (batch out of order)
        $newest = max(array_map(fn (IncomingMessage $message) => $message->occurredAt, $this->messages));

        // check number of message for the same device. Limit will need to be adjusted to include the records created
        // from this batch.
        $mostMessagesForOneDevice = max(array_count_values(
            array_map(fn (IncomingMessage $message) => $message->deviceId, $this->messages),
        ));

        return Device::query()
            ->select('id')
            ->whereKey($this->deviceIds())
            ->with([$relation => fn (HasMany $query) => $query
                ->where($timeColumn, '<=', $newest)
                ->orderByDesc($timeColumn)
                ->limit($limit + $mostMessagesForOneDevice)])
            ->get()
            ->keyBy('id');
    }

    /**
     * @return list<int>
     */
    private function deviceIds(): array
    {
        return array_values(array_unique(array_map(fn (IncomingMessage $message) => $message->deviceId, $this->messages)));
    }
}
