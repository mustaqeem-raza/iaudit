{{-- The question export downloads, one per format in QuestionExport::FORMATS. Used twice on the import page. --}}
<div class="row">
    @foreach ($formats as $format => $label)
        <a class="btn" href="{{ route('questions.export', $format) }}">Download {{ $label }}</a>
    @endforeach
</div>
