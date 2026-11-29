<?php

use App\Actions\MqttIngest\ApplyMessageChecks;
use App\Actions\MqttIngest\ApplyStatusChanges;
use App\Actions\MqttIngest\CopyHealthReportsToDevices;
use App\Actions\MqttIngest\RecordLastSeen;
use App\Actions\MqttIngest\StoreDeviceErrors;
use App\Actions\MqttIngest\StoreHealthReports;
use App\Actions\MqttIngest\StoreReadings;

/*
| What happens to each batch of device messages, per message type: the steps run in
| order by the IngestMessages job. To do something new with a message (broadcast it,
| forward it, notify someone), write an IngestStepInterface class and add it here.
|
| Order matters: a type's store step must come before ApplyMessageChecks, because
| checks that compare with history expect the batch's own rows to be stored already.
|
| Every message type needs a list, even an empty one.
*/
return [

    'steps' => [

        'readings' => [
            StoreReadings::class,
            RecordLastSeen::class,
            ApplyMessageChecks::class,
        ],

        'status' => [
            ApplyStatusChanges::class,
            ApplyMessageChecks::class,
        ],

        'health' => [
            StoreHealthReports::class,
            CopyHealthReportsToDevices::class,
            RecordLastSeen::class,
            ApplyMessageChecks::class,
        ],

        'errors' => [
            StoreDeviceErrors::class,
            RecordLastSeen::class,
            ApplyMessageChecks::class,
        ],
    ],
];
