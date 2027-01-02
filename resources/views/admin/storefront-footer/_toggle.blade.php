<label class="flex items-center gap-2 text-sm font-semibold">
    <input type="hidden" name="{{ $field }}" value="0">
    <input type="checkbox" name="{{ $field }}" value="1" @checked($checked)>
    {{ $caption }}
</label>
