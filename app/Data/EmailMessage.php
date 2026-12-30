<?php

namespace App\Data;

final class EmailMessage
{
    public string $deliveryId = '';

    public ?array $customerOrder = null;

    public ?array $staffOrder = null;

    /**
     * @param array<int, array{email: string, name?: string|null}> $recipients
     * @param array<int, string> $introLines
     * @param array<string, string> $details
     * @param array<int, string> $outroLines
     * @param array<int,array<string,mixed>> $attachments
     * @param array<int,array{title:string,rows:array<int,array{label:string,value:string,depth:int,group:bool}>}> $sections
     * @param array<string, scalar|null> $metadata
     * @param array<int, array{label:string,url:string}> $secondaryActions
     */
    public function __construct(
        public string $key,
        public array $recipients,
        public string $subject,
        public string $heading,
        public array $introLines = [],
        public array $details = [],
        public ?string $actionText = null,
        public ?string $actionUrl = null,
        public array $outroLines = [],
        public ?string $replyTo = null,
        public ?string $replyToName = null,
        public array $metadata = [],
        public array $attachments = [],
        public array $sections = [],
        public array $secondaryActions = [],
    ) {
        // Generated before queue dispatch so retries carry the same ID.
        $this->deliveryId = (string) \Illuminate\Support\Str::uuid();
    }
}
