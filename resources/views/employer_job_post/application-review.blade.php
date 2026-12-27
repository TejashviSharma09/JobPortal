<x-layout>
    <a class="mb-4 inline-block text-sm underline" href="{{ route('employer-job-post.applications', $application->job_id) }}">{{ __('Back to job applications') }}</a>
    <h1 class="mb-4 text-xl font-semibold">{{ __('Recruiter review —') }} {{ $application->user->name }}</h1>
    @if($errors->any())
        <ul class="mb-4 list-disc pl-5 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @php
        $canReview = auth()->user()->can('reviewCandidate', $application); 
    @endphp
    <x-card class="mb-4">
        <p class="font-medium">{{ $application->job->title }}</p>
        <p class="text-sm">{{ __('Status:') }} {{ $application->status->label() }}</p>
        <a class="text-sm underline text-indigo-700" href="{{ route('interviews.show', $application) }}">{{ __('Interview history and scheduling') }}</a>
        <p class="text-sm">{{ __('Expected salary:') }} {{ $application->compensationLabel() }}</p>
        @if($application->job->trashed())
            <p class="text-sm text-slate-600">{{ __('Archived job — read-only review.') }}</p>
        @elseif($application->status->isTerminal())
            <p class="text-sm text-slate-600">{{ __('Terminal application — read-only review.') }}</p>
        @endif
        @if($canReview && $application->status->recruiterTransitions())
            @include('employer_job_post.application-status-form')
        @endif
        @can('downloadCv', $application)
            <x-link-button :href="route('job-applications.cv.download', $application)">{{ __('Download CV') }}</x-link-button>
        @endcan
    </x-card>

    <x-card class="mb-4">
        <h2 class="mb-2 text-lg font-medium">{{ __('Recruiter notes') }}</h2>
        <p class="mb-3 text-sm text-slate-600">{{ __('Internal, append-only notes visible to authorized recruitment teammates. Keep notes relevant to the role; add a correction as a new note.') }}</p>
        @if($canReview)
            <form class="mb-4 space-y-2" method="POST" action="{{ route('job-applications.notes.store', $application) }}">
                @csrf
                <label class="block text-sm">{{ __('New note') }}
                    <textarea class="block w-full rounded border border-slate-300 p-2" name="body" rows="3" maxlength="2000" required>{{ is_string(old('body')) ? old('body') : '' }}</textarea>
                </label>
                <x-button>{{ __('Add note') }}</x-button>
            </form>
        @endif
        @forelse($notes as $note)
            <div class="mb-3 border-t border-slate-200 pt-3">
                <p class="text-sm font-medium">{{ $note->author->name }} · {{ \App\Services\Localization::dateTime($note->created_at) }}</p>
                <p class="mt-1 break-words whitespace-pre-line">{{ $note->body }}</p>
            </div>
        @empty
            <p>{{ __('No recruiter notes yet.') }}</p>
        @endforelse
        {{ $notes->links() }}
    </x-card>

    <x-card class="mb-4">
        <h2 class="mb-2 text-lg font-medium">{{ __('Candidate evaluations') }}</h2>
        <p class="mb-3 text-sm text-slate-600">{{ __('One scorecard per reviewer. Rate role-relevant evidence from 1 (insufficient) to 5 (strong). Scores do not automatically change application status.') }}</p>
        @if($canReview)
            <form method="POST" action="{{ route('job-applications.evaluation.save', $application) }}" class="mb-4 space-y-3">
                @csrf
                @method('PUT')
                <input type="hidden" name="revision" value="{{ $ownEvaluation?->revision ?? 0 }}">
                @foreach(['technical_score' => __('Role skills'), 'experience_score' => __('Relevant experience'), 'communication_score' => __('Communication')] as $field => $label)
                    @php
                        $selected = $errors->has('revision') ? $ownEvaluation?->{$field} : old($field, $ownEvaluation?->{$field});
                    @endphp
                    <label class="block text-sm">{{ $label }}
                        <select class="block rounded border p-2" name="{{ $field }}" required>
                            <option value="">{{ __('Choose score') }}</option>
                            @for($score = 1; $score <= 5; $score++)
                                <option value="{{ $score }}" @selected($selected == $score)>{{ $score }}</option>
                            @endfor
                        </select>
                    </label>
                @endforeach
                <label class="block text-sm">{{ __('Recommendation') }}
                    <select class="block rounded border p-2" name="recommendation" required>
                        <option value="">{{ __('Choose recommendation') }}</option>
                        @foreach(\App\Enums\EvaluationRecommendation::cases() as $recommendation)
                            <option value="{{ $recommendation->value }}" @selected(($errors->has('revision') ? $ownEvaluation?->recommendation?->value : old('recommendation', $ownEvaluation?->recommendation?->value)) === $recommendation->value)>{{ $recommendation->label() }}</option>
                        @endforeach
                    </select>
                </label>
                @php
                    $summary = $errors->has('revision')
                        ? $ownEvaluation?->summary
                        : old('summary', $ownEvaluation?->summary);
                @endphp
                <label class="block text-sm">{{ __('Evidence / summary') }}
                    <textarea name="summary" class="block w-full rounded border p-2" rows="3" maxlength="2000">{{ is_string($summary) ? $summary : '' }}</textarea>
                </label>
                <x-button>{{ $ownEvaluation ? __('Update my evaluation') : __('Save my evaluation') }}</x-button>
            </form>
        @endif
        @forelse($evaluations as $evaluation)
            <div class="mb-3 border-t border-slate-200 pt-3">
                <p class="font-medium">{{ $evaluation->reviewer->name }} · {{ $evaluation->recommendation->label() }}</p>
                <p class="text-xs text-slate-600">{{ __('Updated') }} {{ \App\Services\Localization::dateTime($evaluation->updated_at) }}</p>
                <p class="mt-1 text-sm">{{ __('Skills:') }} {{ $evaluation->technical_score }}{{ __('/5 · Experience:') }} {{ $evaluation->experience_score }}{{ __('/5 · Communication:') }} {{ $evaluation->communication_score }}/5</p>
                @if($evaluation->summary)
                    <p class="mt-1 whitespace-pre-line break-words">{{ $evaluation->summary }}</p>
                @endif
            </div>
        @empty
            <p>{{ __('No evaluations yet.') }}</p>
        @endforelse
        {{ $evaluations->links() }}
    </x-card>

    <x-card>
        <h2 class="mb-2 text-lg font-medium">{{ __('Application status history') }}</h2>
        @forelse($history as $entry)
            <div class="mb-2 border-t border-slate-200 pt-2">
                <p>{{ $entry->from_status?->label() ?? __('Initial record') }} → {{ $entry->to_status->label() }}</p>
                <p class="text-xs text-slate-600">{{ $entry->actor?->name ?? __('Recorded status') }} · {{ \App\Services\Localization::dateTime($entry->occurred_at) }}</p>
            </div>
        @empty
            <p>{{ __('No status history available.') }}</p>
        @endforelse
        {{ $history->links() }}
    </x-card>
</x-layout>
