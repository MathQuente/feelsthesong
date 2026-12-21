<?php

return [
    // Termos de busca por genero, priorizando nomes mais reconheciveis.
    // O genero daqui substitui o generico "Brazilian" do iTunes.
    // Termos repetidos entre generos sao removidos automaticamente ao importar.
    'import_terms' => [
        'Pop' => [
            'Taylor Swift', 'Ariana Grande', 'Ed Sheeran', 'Dua Lipa', 'Bruno Mars',
            'Billie Eilish', 'The Weeknd', 'Justin Bieber', 'Katy Perry', 'Rihanna',
            'Adele', 'Lady Gaga', 'Shawn Mendes', 'Camila Cabello', 'Miley Cyrus',
            'Sia', 'Selena Gomez', 'Charlie Puth', 'Post Malone', 'Harry Styles',
            'Olivia Rodrigo', 'Doja Cat', 'Sam Smith', 'Ellie Goulding', 'Zara Larsson',
            'Halsey', 'Demi Lovato', 'Meghan Trainor', 'Jason Derulo', 'Maroon 5',
            'OneRepublic', 'Kesha', 'P!nk', 'Christina Aguilera', 'Britney Spears',
            'Madonna', 'Whitney Houston', 'Mariah Carey', 'Michael Jackson',
            'Elton John', 'George Michael', 'Backstreet Boys',
            'NSYNC', 'Spice Girls', 'Jonas Brothers', '5 Seconds of Summer',
            'Anitta', 'Ivete Sangalo', 'Claudia Leitte', 'Pabllo Vittar', 'Iza',
            'Ludmilla', 'Sandy e Junior', 'Ana Vilela', 'Marina Sena', 'Priscilla Alcantara',
            'Vanessa da Mata', 'Wanessa Camargo', 'Tiago Iorc', 'Lucas Lucco', 'Giulia Be',
            'Gabriel Diniz', 'Baco Exu do Blues', 'Liniker', 'Restart', 'Cassia Eller',
            'Roupa Nova', 'Biquini Cavadao', 'Nenhum de Nos', 'Avril Lavigne',
        ],

        'Rock' => [
            'Coldplay', 'Imagine Dragons', 'Foo Fighters', 'Linkin Park', 'Queen',
            'Nirvana', 'AC/DC', 'Red Hot Chili Peppers', 'Metallica', 'Guns N Roses',
            'Green Day', 'The Beatles', 'Radiohead', 'Muse', 'Arctic Monkeys',
            'Pearl Jam', 'System of a Down', 'Aerosmith', 'U2', 'Nickelback',
            'The Rolling Stones', 'Led Zeppelin', 'Pink Floyd', 'The Who', 'Deep Purple',
            'Black Sabbath', 'Iron Maiden', 'Judas Priest', 'Van Halen', 'Bon Jovi',
            'Def Leppard', 'Whitesnake', 'Scorpions', 'Rage Against the Machine', 'Panic at the Disco',
            'My Chemical Romance', 'Paramore', 'Evanescence', 'Three Days Grace', 'Disturbed', 'Slipknot',
            'Legiao Urbana', 'Titas', 'Cazuza', 'Capital Inicial', 'Skank',
            'O Rappa', 'Charlie Brown Jr', 'CPM 22', 'NX Zero', 'Fresno',
            'Los Hermanos', 'Raimundos', 'Pitty', 'Barao Vermelho', 'Engenheiros do Hawaii',
            'Ultraje a Rigor', 'Paralamas do Sucesso', 'Jota Quest', 'Kid Abelha', 'Detonautas',
            'RPM', 'Raul Seixas', 'Mutantes', 'Secos e Molhados', 'Angra',
            'Dire Straits', 'Sepultura', 'Ratos de Porao', 'Chico Science e Nacao Zumbi', 'Frejat', 'Cassia Eller',
        ],

        'MPB' => [
            'Caetano Veloso', 'Chico Buarque', 'Gilberto Gil', 'Elis Regina', 'Maria Bethania',
            'Djavan', 'Milton Nascimento', 'Marisa Monte', 'Tom Jobim', 'Vinicius de Moraes',
            'Adriana Calcanhotto', 'Nando Reis', 'Seu Jorge', 'Ana Carolina', 'Roberto Carlos',
            'Rita Lee', 'Zeca Baleiro', 'Marcos Valle', 'Joao Bosco', 'Baden Powell',
            'Toquinho', 'Gal Costa', 'Jorge Ben Jor', 'Clara Nunes', 'Dorival Caymmi',
            'Cartola', 'Noel Rosa', 'Paulinho da Viola', 'Tim Maia', 'Belchior',
        ],

        'Rap' => [
            'Matue', 'Djonga', 'Racionais MCs', 'WIU', 'Teto',
            'Veigh', 'Sant', 'Ryu', 'Derek', 'BK',
            'Filipe Ret', 'Recayd Mob', 'Orochi', 'Emicida', 'Criolo',
            'Rashid', 'MV Bill', 'Marcelo D2', 'L7nnon', 'Projota',
            'Xama', 'Costa Gold', 'Hungria Hip Hop', 'Mano Brown', 'Gabriel o Pensador',
            'Karol Conka', 'Sabotage', 'Baco Exu do Blues', 'Chefin', 'Duquesa',
            'Eminem', 'Drake', 'Kendrick Lamar', 'J. Cole', 'Travis Scott',
            'Kanye West', 'Jay-Z', 'Nicki Minaj', 'Cardi B', '21 Savage',
            'Lil Wayne', 'Snoop Dogg', 'Dr. Dre', '50 Cent', 'Tupac',
            'The Notorious B.I.G.', 'Nas', 'Future', 'Lil Baby', 'Megan Thee Stallion',
            'Childish Gambino', 'Tyler the Creator', 'Juice WRLD', 'DaBaby', 'Rick Ross',
            'Missy Elliott', 'Busta Rhymes', 'Wiz Khalifa', 'Ice Cube', 'Public Enemy',
        ],

        'K-Pop' => [
            'BTS', 'BLACKPINK', 'TWICE', 'Stray Kids', 'EXO',
            'NewJeans', 'aespa', 'Seventeen', 'ITZY', 'ENHYPEN',
            'ATEEZ', 'NCT 127', 'Red Velvet', 'IVE', 'TXT',
            'GOT7', 'Monsta X', 'Shinee', 'Super Junior', 'Girls Generation',
            '2NE1', 'Big Bang', 'Psy', 'iKON', 'Winner',
            'Mamamoo', 'Oh My Girl', 'GFriend', 'Le Sserafim', 'Treasure', '(G)I-DLE',
            'ILLIT', 'Hearts2Hearts', 'LISA', 'JENNIE', 'NAYEON', 'CHUU', 'YUQI', 'MINNIE',
        ],

        'Forró' => [
            'Luiz Gonzaga', 'Wesley Safadao', 'Avioes do Forro', 'Dominguinhos', 'Elba Ramalho',
            'Solange Almeida', 'Mari Fernandez', 'Ze Vaqueiro', 'Xand Aviao', 'Simone Mendes',
            'Nattan', 'Barões da Pisadinha', 'Calcinha Preta', 'Flavio Jose', 'Trio Nordestino',
            'Ze Ramalho', 'Geraldo Azevedo', 'Jackson do Pandeiro', 'Garota Safada', 'Joao Gomes',
            'Matheus Fernandes', 'Felipe Amorim', 'Israel Novaes', 'Amado Batista', 'Falamansa',
            'Limao com Mel', 'Frank Aguiar', 'Bell Marques', 'Alavontade', 'Pablo',
        ],

        'Sertanejo' => [
            'Henrique e Juliano', 'Marilia Mendonca', 'Jorge e Mateus', 'Gusttavo Lima', 'Zeze Di Camargo e Luciano',
            'Chitaozinho e Xororo', 'Maiara e Maraisa', 'Simone e Simaria', 'Hugo e Guilherme', 'Bruno e Marrone',
            'Victor e Leo', 'Fernando e Sorocaba', 'Zé Neto e Cristiano', 'Israel e Rodolffo', 'Ana Castela',
            'Luan Santana', 'Michel Telo', 'Gustavo Mioto', 'George Henrique e Rodrigo', 'Matheus e Kauan',
            'Leonardo', 'Sergio Reis', 'Almir Sater', 'Cesar Menotti e Fabiano', 'Paula Fernandes',
            'Naiara Azevedo', 'Felipe Araujo', 'Trio Parada Dura', 'Roberta Miranda', 'Daniel',
        ],

        'Funk' => [
            'MC Kevinho', 'MC Livinho', 'Kevin o Chris', 'Leo Santana', 'Pedro Sampaio',
            'MC Don Juan', 'Dennis DJ', 'MC Ryan SP', 'MC Hariel', 'MC Cabelinho',
            'MC Gui', 'Valesca Popozuda', 'Mr. Catra', 'Nego do Borel', 'Naldo Benny',
            'Tati Zaqui', 'MC Zaac', 'MC WM', 'MC Rebecca', 'MC Pedrinho',
            'Bonde do Tigrao', 'Furacao 2000', 'MC Marcinho', 'Claudinho e Buchecha', 'Cidinho e Doca',
            'Ludmilla', 'Anitta', 'MC Poze do Rodo', 'MC Guime', 'Aldair Playboy',
        ],

        'Pagode' => [
            'Zeca Pagodinho', 'Thiaguinho', 'Ferrugem', 'Turma do Pagode', 'Diogo Nogueira',
            'Alcione', 'Beth Carvalho', 'Martinho da Vila', 'Arlindo Cruz', 'Fundo de Quintal',
            'Exaltasamba', 'Art Popular', 'Sorriso Maroto', 'Molejo', 'Raça Negra',
            'Grupo Revelacao', 'Pixote', 'Belo', 'So Pra Contrariar', 'Jorge Aragao',
            'Dudu Nobre', 'Mumuzinho', 'Pericles', 'Leci Brandao', 'Elza Soares',
            'Candeia', 'Nei Lopes', 'Xande de Pilares', 'Katinguele', 'Almir Guineto',
        ],

        'Axé' => [
            'Chiclete com Banana', 'Bell Marques', 'É o Tchan', 'Psirico', 'Harmonia do Samba',
            'Timbalada', 'Cheiro de Amor', 'Parangole', 'Daniela Mercury', 'Netinho',
            'Banda Eva', 'Asa de Aguia', 'Terra Samba', 'Babado Novo', 'Araketu',
            'Olodum', 'Margareth Menezes', 'Durval Lelys', 'Saulo Fernandes', 'Xanddy',
            'Carla Perez', 'Gera Samba', 'Filhos de Jorge', 'Reflexus', 'Muzenza',
            'Cortejo Afro', 'Malê Debalê', 'Ile Aiye', 'Ivete Sangalo', 'Claudia Leitte',
        ],

        'Eletrônica' => [
            'Alok', 'Vintage Culture', 'KVSH', 'Illusionize', 'Calvin Harris',
            'David Guetta', 'Martin Garrix', 'Marshmello', 'Avicii', 'Kygo',
            'Zedd', 'Tiesto', 'Armin van Buuren', 'Skrillex', 'Diplo',
            'Deadmau5', 'Swedish House Mafia', 'Above and Beyond', 'Alesso', 'Steve Aoki',
            'Hardwell', 'Afrojack', 'Fisher', 'John Summit', 'Disclosure',
            'Black Coffee', 'Robin Schulz', 'Dimitri Vegas e Like Mike', 'Galantis', 'Don Diablo',
        ],

        'Latin' => [
            'Bad Bunny', 'J Balvin', 'Karol G', 'Shakira', 'Daddy Yankee',
            'Rauw Alejandro', 'Feid', 'Manuel Turizo', 'Maluma', 'Ozuna',
            'Anuel AA', 'Nicky Jam', 'Wisin y Yandel', 'Don Omar', 'Farruko',
            'Becky G', 'Rosalia', 'Peso Pluma', 'Christian Nodal', 'Luis Miguel',
            'Marc Anthony', 'Ricky Martin', 'Enrique Iglesias', 'Juanes', 'Carlos Vives',
            'Mana', 'RBD', 'Thalia', 'Prince Royce', 'Romeo Santos',
        ],

        'Gospel' => [
            'Aline Barros', 'Fernandinho', 'Gabriela Rocha', 'Isadora Pompeo', 'Thalles Roberto',
            'Preto no Branco', 'Casa Worship', 'Ministerio Zoe', 'Diante do Trono', 'Bruna Karla',
            'Cassiane', 'Ana Paula Valadao', 'Davi Sacer', 'Andre Valadao', 'Gabriel Guedes',
            'Kleber Lucas', 'Regis Danese', 'Toque no Altar', 'Renascer Praise', 'Fruto Sagrado',
            'Anderson Freire', 'Eyshila', 'Soraya Moraes', 'Midian Lima', 'Damares',
            'Fernanda Brum', 'Voz da Verdade', 'Comunidade Adonai', 'Isaias Saad', 'Gean Marques',
        ],

        'R&B/Soul' => [
            'Beyonce', 'Alicia Keys', 'John Legend', 'SZA', 'Frank Ocean',
            'H.E.R.', 'Usher', 'Chris Brown', 'Ne-Yo', 'Trey Songz',
            'Miguel', 'Jhene Aiko', 'Kehlani', 'Daniel Caesar', 'Anderson Paak',
            'Mary J. Blige', 'Erykah Badu', 'Lauryn Hill', "D'Angelo", 'Maxwell',
            'Sade', 'Aaliyah', 'Brandy', 'TLC', "Destiny's Child",
            'Boyz II Men', 'Toni Braxton', 'Ashanti', 'Ciara', 'Khalid',
        ],

        'Brega' => [
            'Reginaldo Rossi', 'Waldick Soriano', 'Amado Batista', 'Wando', 'Nelson Ned',
            'Odair Jose', 'Agnaldo Timoteo', 'Sidney Magal', 'Fabio Jr', 'Benito di Paula',
            'Antonio Marcos',
        ],
    ],
];
