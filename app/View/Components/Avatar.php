<?php 

namespace App\View\Components;

use App\Models\User;
use Illuminate\View\Component;

class Avatar extends Component
{
    public string $classes;
    public ?string $url;

    public function __construct(
        public User $user,
        public string $size = 'small'
    ) {
        $this->classes = match ($size) {
            'small' => 'w-9 h-9 text-sm',
            'medium' => 'w-20 h-20 text-xl',
            'large' => 'w-32 h-32 text-3xl',
            default => 'w-9 h-9 text-sm',
        };

        $this->url = $user->avatarUrl($size);
    }

    public function render()
    {
        return view('components.avatar');
    }
} 