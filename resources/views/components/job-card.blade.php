<x-card class="mb-4">
    <div class="flex justify-between mb-4">
        <h2 class="text-lg">{{ $job->title }}</h2>
        <div class="text-slate-500">
            {{ $job->compensationLabel() }}
        </div>
    </div>
    <div class="mb-4 flex items-center justify-between text-sm text-slate-500">
        <div class="flex space-x-4">
            <div>
            @if($job->relationLoaded('employer') && $job->employer_id !== null && ($job->company_id === null || $job->employer?->company_id !== $job->company_id))
                {{ $job->employer?->company_name ?? 'Company' }} (ownership under review)
            @else
                {{ $job->company?->name ?? 'Company under review' }}
            @endif
            </div>
            <div>{{ $job->locationRecord?->display_name ?? $job->location }}</div>
            @if ($job->deleted_at) 
                <span class="text-sm text-red-500">Deleted</span>
            @endif 
        </div>
        <div class="flex space-x-1">
            <x-tag>
                <a href="{{ route("jobs.index", ["experience" => $job->experience->value]) }}">
                    {{ Str::ucfirst($job->experience->value) }}
                </a>
            </x-tag>
            <x-tag>
                <a href="{{ route("jobs.index", ["category" => ($job->categoryRecord?->name ?? $job->category)]) }}">
                    {{ $job->categoryRecord?->name ?? $job->category }}
                </a>
            </x-tag>
        </div>
    </div>
    @if($job->work_arrangement || $job->employment_type)
        <p class="mb-2 text-sm text-slate-600">{{ ucfirst($job->work_arrangement?->value ?? '') }} {{ str_replace('_', ' ', $job->employment_type?->value ?? '') }}</p>
    @endif
    <!-- <p>{{ nl2br($job->description) }}</p> -->
    
    {{ $slot }}

</x-card>