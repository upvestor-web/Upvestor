@extends('admin.layout')

@section('content')
    <div class="page-header">
        <h4 class="page-title">{{ __('Amenities by Category') }}</h4>
        <ul class="breadcrumbs">
            <li class="nav-home">
                <a href="{{ route('admin.dashboard') }}">
                    <i class="flaticon-home"></i>
                </a>
            </li>
            <li class="separator">
                <i class="flaticon-right-arrow"></i>
            </li>
            <li class="nav-item">
                <a href="#">{{ __('Listing Specifications') }}</a>
            </li>
            <li class="separator">
                <i class="flaticon-right-arrow"></i>
            </li>
            <li class="nav-item">
                <a href="#">{{ __('Amenities by Category') }}</a>
            </li>
        </ul>
    </div>

    <div class="row">

        <div class="col-md-12">
            <div class="card">

                <div class="card-header">
                    <div class="row align-items-center">
                        <div class="col-lg-4">
                            <div class="card-title">{{ __('Amenities by Category') }}</div>
                        </div>
                        <div class="col-lg-3">
                            <select name="category" class="form-control category" id="category">
                                <option value="all">{{ __('All Category') }}</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}"
                                        {{ request()->query('category') == $category->id ? 'selected' : null }}>
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-sm-6 col-lg-4 offset-lg-1 mt-2 mt-lg-0">
                            <div class="text-right">
                                <a href="#" data-toggle="modal" data-target="#createModal"
                                    class="btn btn-primary btn-sm"><i class="fas fa-plus"></i>
                                    {{ __('Add') }}</a>

                                <button class="btn btn-danger btn-sm ml-2 d-none bulk-delete"
                                    data-href="{{ route('admin.listing_specification.bulk_delete_category_aminites') }}">
                                    <i class="flaticon-interface-5"></i> {{ __('Delete') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <div class="row">
                        <div class="col">
                            @if (count($aminites) == 0)
                                <h3 class="text-center mt-2">{{ __('NO CATEGORY BY AMENITIE FOUND') . '!' }}</h3>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-striped mt-3" id="basic-datatables">
                                        <thead>
                                            <tr>
                                                <th scope="col">
                                                    <input type="checkbox" class="bulk-check" data-val="all">
                                                </th>
                                                <th scope="col">{{ __('Title') }}</th>
                                                <th scope="col">{{ __('Category Name') }}</th>
                                                <th scope="col">{{ __('Icon') }}</th>
                                                <th scope="col">{{ __('Actions') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($aminites as $amenitie)
                                                <tr>
                                                    <td>
                                                        <input type="checkbox" class="bulk-check"
                                                            data-val="{{ $amenitie->id }}">
                                                    </td>
                                                    <td>
                                                        {{ strlen($amenitie->title) > 20 ? mb_substr($amenitie->title, 0, 20, 'UTF-8') . '...' : $amenitie->title }}
                                                    </td>
                                                    <td>
                                                        {{ @$amenitie->category_name }}

                                                    </td>
                                                    <td><i class="{{ $amenitie->icon }}"></i></td>
                                                    <td>
                                                        <a class="btn btn-secondary btn-sm mr-1  mt-1 editBtn"
                                                            href="#" data-toggle="modal" data-target="#editModal"
                                                            data-id="{{ $amenitie->id }}"
                                                            data-icon="{{ $amenitie->icon }}"
                                                            data-language_id="{{ $amenitie->language_id }}"
                                                            data-category_id="{{ $amenitie->category_id }}"
                                                            data-title="{{ $amenitie->title }}">
                                                            <span class="btn-label">
                                                                <i class="fas fa-edit"></i>
                                                            </span>
                                                        </a>

                                                        <form class="deleteForm d-inline-block"
                                                            action="{{ route('admin.listing_specification.delete_category_aminites', ['id' => $amenitie->id]) }}"
                                                            method="post">
                                                            @csrf
                                                            <button type="submit"
                                                                class="btn btn-danger btn-sm  mt-1 deleteBtn">
                                                                <span class="btn-label">
                                                                    <i class="fas fa-trash"></i>
                                                                </span>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="card-footer"></div>
            </div>
        </div>
    </div>

    {{-- create modal --}}
    @include('admin.category_aminities.create')

    {{-- edit modal --}}
    @include('admin.category_aminities.edit')

@endsection
@section('script')
    <script>
        $('select[name="language_id"]').on('change', function() {
            var selected_language_id = $(this).val();
            var categorySelect = $('select[name="category_id"]');
            categorySelect.empty();

            if (selected_language_id) {
                $.ajax({
                    url: baseUrl + 'admin/listing-specification/category-ammenities/get-category/' +
                        selected_language_id,
                    type: 'GET',
                    data: {
                        language_id: selected_language_id
                    },
                    success: function(response) {
                        if (response.categories && response.categories.length > 0) {
                            categorySelect.append($('<option>', {
                                value: '',
                                text: 'Select a Category',
                                disabled: false,
                                selected: true
                            }));

                            $.each(response.categories, function(index, category) {
                                categorySelect.append($('<option>', {
                                    value: category.id,
                                    text: category.name
                                }));
                            });

                        }
                    },
                    error: function() {
                        console.error('Error fetching Countries');
                    }
                });
            }


        });
    </script>
    <script>
        $(document).on('change', '#category', function(e) {
            var category = $("option:selected", this).val();
            if (category) {
                location.href =  "?language=" + "{{ request()->query('language') }}" +  "&category=" + category;
            }
        });
    </script>
@endsection
