{{--
    Before and after values of changed fields, as in the mockup: "Question: <del>old</del> <ins>new</ins>".
    $changes comes from QuestionVersionService::describe(). Used by the Versions page and the
    import's Dry run step.
--}}
<div class="diff">
    @foreach ($changes as $change)
        <span><span class="lbl">{{ $change['label'] }}:</span> <del>{{ $change['before'] }}</del> <ins>{{ $change['after'] }}</ins></span>
    @endforeach
</div>
