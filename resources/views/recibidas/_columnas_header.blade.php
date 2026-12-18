@php $headings = \App\Helpers\RecibidaMapper::headings(); @endphp
<th>{{ $headings[0] }}</th>
<th title="PDF">P</th>
<th title="XML">X</th>
<th title="Red de documentos">R</th>
@foreach(array_slice($headings, 1) as $heading)
    <th>{{ $heading }}</th>
@endforeach
