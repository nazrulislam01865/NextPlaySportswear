{{ filled($filters['tag']) ? 'Tag: '.$filters['tag'] : (filled($filters['q']) ? 'Search: '.$filters['q'] : ($activeFilterCount > 0 ? 'Filtered Products' : 'All Products')) }}
