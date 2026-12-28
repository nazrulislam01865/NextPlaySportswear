import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../public/js/admin-direct-invoices.js', import.meta.url), 'utf8');
const mb = 1024 * 1024;
function setup(savedName = '', otherFiles = [], noDataTransfer = false) {
    class DataTransfer {
        files = [];
        items = { add: file => this.files.push(file) };
    }
    const window = {};
    const ctx = vm.createContext({window, ...(noDataTransfer ? {} : {DataTransfer})});
    vm.runInContext(source, ctx);
    const row = {artwork_name:savedName, remove_artwork:false};
    const input = {files:[], focus(){}, click(){}, set value(value){ if(value === '') this.files=[]; }};
    input.form = {querySelectorAll:() => [input, ...otherFiles.map(file => ({files:[file]}))]};
    let focus = '';
    const uploader = window.directInvoiceArtwork(row);
    uploader.$refs = {
        input, replace:{focus:()=>focus='replace'}, undo:{focus:()=>focus='undo'},
    };
    uploader.$root = {querySelector:()=>({focus:()=>focus='browse'})};
    uploader.$nextTick = fn => fn();
    return {uploader,row,input,getFocus:()=>focus};
}
const file = (name, size = 5120) => ({name,size});
const event = (...files) => ({dataTransfer:{files, types:['Files']}});

test('direct invoice artwork keeps exactly one supported file, enforcement includes exact 25 MB and aggregate 50 MB boundaries', () => {
    const {uploader} = setup('',[file('other.jpg', 25*mb)]);
    assert.equal(uploader.validate([file('limit.pdf',25*mb)]), true);
    assert.equal(uploader.validate([file('excess.pdf',25*mb+1)]), false);
    assert.match(uploader.error,/25 MB/);
    assert.equal(uploader.validate([file('empty.png',0)]), false);
    assert.equal(uploader.validate([file('unknown.svg')]), false);
    assert.equal(uploader.validate([file('safe.pdf'),file('other.png')]), false);
    const aggregate = setup('',[file('one.jpg',25*mb),file('two.png',25*mb)]).uploader;
    assert.equal(aggregate.validate([file('over.jpg',1)]), false);
    assert.match(aggregate.error,/50 MB/);
});

test('drop writes to the native multipart FileList and rejected drop retains the accepted selection', () => {
    const {uploader,input,row} = setup('saved.png');
    const accepted = file('new.webp',2*mb);
    uploader.drop(event(accepted));
    assert.equal(input.files[0],accepted);
    assert.equal(uploader.fileName,'new.webp');
    assert.equal(uploader.fileType,'WEBP');
    assert.equal(uploader.fileSize,'2.0 MB');
    assert.equal(row.remove_artwork,false);
    uploader.drop(event(file('rejected.exe')));
    assert.equal(input.files[0],accepted);
    assert.equal(uploader.fileName,'new.webp');
    assert.match(uploader.error,/Choose a PDF/);
});

test('replace cancellation restores saved artwork; removal is reversible and selection restores focus', () => {
    const {uploader,row,input,getFocus} = setup('saved.png');
    uploader.remove();
    assert.equal(row.remove_artwork,true);
    assert.equal(getFocus(),'undo');
    uploader.undoRemove();
    assert.equal(row.remove_artwork,false);
    assert.equal(getFocus(),'replace');
    input.files=[file('replacement.jpg')];
    uploader.choose(input.files);
    assert.equal(uploader.fileName,'replacement.jpg');
    assert.equal(getFocus(),'replace');
    uploader.remove();
    assert.equal(row.remove_artwork,false);
    assert.equal(input.files.length,0);
    assert.equal(uploader.fileName,'');
    assert.equal(getFocus(),'replace');
});

test('independent artwork state and unsupported drag/drop fall back to the normal picker without submitting an untracked file', () => {
    const {uploader,input} = setup('',[],true);
    uploader.drop(event(file('valid.png')));
    assert.equal(input.files.length,0);
    assert.equal(uploader.fileName,'');
    assert.match(uploader.error,/Browse Files/);
    const a=setup(), b=setup();
    a.uploader.drop(event(file('first.jpeg')));
    b.uploader.drop(event(file('second.pdf')));
    a.uploader.remove();
    assert.equal(a.input.files.length,0);
    assert.equal(b.input.files[0].name,'second.pdf');
    assert.equal(b.uploader.fileName,'second.pdf');
});

test('artwork component uses shared Media Upload UI, native private multipart submission and accessible replacement controls', () => {
    const blade = fs.readFileSync(new URL('../../resources/views/admin/direct-invoices/partials/artwork.blade.php',import.meta.url),'utf8');
    assert.match(blade,/<x-admin\.media-upload\.dropzone/);
    assert.match(blade,/type="file"/);
    assert.match(blade,/\[artwork\]/);
    assert.match(blade,/\[remove_artwork\]/);
    assert.match(blade,/aria-live="polite"/);
    assert.match(blade,/Undo remove/);
    assert.doesNotMatch(blade,/Storage::url|createObjectURL|attachment\['path'\]/);
});
