@if(count($aminities) > 0)
        @foreach ($aminities as $amenity)
            <input type="checkbox" id="{{ $amenity->id }}" name="{{ $language->code }}_aminities[]"
                value="{{ $amenity->id }}">
            <label class="amenities-label {{ $language->direction == 1 ? 'ml-2 mr-0' : 'mr-2' }}"
                for="{{ $amenity->id }}">{{ $amenity->title }}</label>
        @endforeach
@endif
