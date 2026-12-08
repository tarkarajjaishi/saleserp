@extends('backend.layout.main')

@section('content')
<section class="forms"><div class="container-fluid mt-3">
    <h3>Asset Categories</h3>
    @include('asset::partials.nav')
    <x-success-message key="message" />
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="card mb-3"><div class="card-body"><form method="POST" action="{{ route('assets.categories.store') }}">@csrf
        <div class="row"><div class="col-md-4 form-group"><label>Name *</label><input class="form-control" name="name" required></div><div class="col-md-6 form-group"><label>Description</label><input class="form-control" name="description"></div><div class="col-md-2 form-group"><label>&nbsp;</label><button class="btn btn-primary btn-block" type="submit">Add</button></div></div>
    </form></div></div>
    <div class="card"><div class="card-body table-responsive"><table class="table table-striped"><thead><tr><th>Name</th><th>Description</th><th>Assets</th><th>Actions</th></tr></thead><tbody>
        @forelse($categories as $category)
            <tr><td colspan="4"><form method="POST" action="{{ route('assets.categories.update', $category) }}" class="form-inline">@csrf @method('PUT')
                <input class="form-control mr-2" name="name" value="{{ $category->name }}" required aria-label="Category name">
                <input class="form-control mr-2" name="description" value="{{ $category->description }}" aria-label="Description">
                <span class="mr-3">{{ $category->assets_count }} assets</span>
                <button class="btn btn-sm btn-outline-primary mr-2" type="submit">Save</button>
            </form>@if(!$category->assets_count)<form method="POST" action="{{ route('assets.categories.destroy', $category) }}" class="d-inline">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Delete this unused category?')">Delete</button></form>@endif</td></tr>
        @empty<tr><td colspan="4" class="text-muted">No categories.</td></tr>@endforelse
    </tbody></table>{{ $categories->links() }}</div></div>
</div></section>
@endsection
