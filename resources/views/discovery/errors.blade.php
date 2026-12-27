@if($errors->any())
    <ul class="mb-3 list-disc pl-5 text-sm text-red-700">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
